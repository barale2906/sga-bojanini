<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Auth\Application\DTOs\SignerInput;
use App\Modules\Auth\Application\Services\SignerSnapshotResolver;
use App\Modules\Inventory\Application\Services\LowStockAlertDigest;
use App\Modules\Inventory\Domain\Services\BatchNoteService;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementSignatureModel;
use Illuminate\Support\Facades\DB;

class ConfirmMovementUseCase
{
    public function __construct(
        private readonly RegisterExitUseCase $exitUseCase,
        private readonly TransferStockUseCase $transferUseCase,
        private readonly AdjustStockUseCase $adjustUseCase,
        private readonly RegisterReturnUseCase $returnUseCase,
        private readonly WriteOffExpiredUseCase $writeOffUseCase,
        private readonly RegisterLossUseCase $lossUseCase,
        private readonly SignerSnapshotResolver $signerResolver,
        private readonly BatchNoteService $batchNoteService,
        private readonly LowStockAlertDigest $lowStockDigest,
    ) {}

    /**
     * Aplica el stock de un comprobante pendiente y completa sus firmas.
     *
     * Las firmas registradas se resuelven ANTES de abrir la transacción: si el
     * usuario no tiene firma o el PIN es inválido no se toca el inventario.
     * La firma se copia al comprobante (snapshot), así el documento no cambia
     * aunque el usuario actualice su firma después.
     *
     * @param array{delivered_by?: SignerInput, received_by: SignerInput} $signers
     *        Sin `delivered_by` se conserva la firma de entrega ya registrada.
     * @param int $actingUserId usuario autenticado que confirma (dueño de la firma "stored")
     *
     * @throws \DomainException si el documento no está pendiente, no tiene líneas,
     *                          le falta una firma o entrega y recibe la misma persona
     * @throws \App\Modules\Auth\Domain\Exceptions\SignatureNotRegisteredException
     * @throws \App\Modules\Auth\Domain\Exceptions\InvalidSignaturePinException
     */
    public function execute(int $documentId, array $signers, int $actingUserId): MovementDocumentModel
    {
        $this->assertPending(MovementDocumentModel::findOrFail($documentId));

        $rows = $this->signerResolver->resolveAll($signers, $actingUserId);

        $this->lowStockDigest->batch(fn () => DB::transaction(function () use ($documentId, $rows) {
            $document = MovementDocumentModel::lockForUpdate()->findOrFail($documentId);
            $this->assertPending($document);
            $this->assertBothSigners($document, $rows);

            $movements = $document->movements()->get();

            if ($movements->isEmpty()) {
                throw new \DomainException('El comprobante no tiene líneas: debe anularse.');
            }

            foreach ($movements as $movement) {
                // Comprobantes antiguos con kits: sus líneas quedaron confirmadas
                // (stock ya descontado) dentro de un documento pendiente.
                if ($movement->status === MovementStatus::CONFIRMED) {
                    continue;
                }

                // La línea deja de apartar stock justo antes de descontarlo.
                $movement->status = MovementStatus::CONFIRMED;
                $movement->save();

                $this->applyStockByType($movement);

                // La nota del ítem solo se anota en el lote cuando el movimiento se confirma.
                if ($movement->batch_id !== null) {
                    $this->batchNoteService->append(
                        (int) $movement->batch_id,
                        (string) ($movement->movement_type->value ?? $movement->movement_type),
                        $movement->item_notes,
                        $movement->user_id,
                        $movement->movement_date,
                    );
                }
            }

            foreach ($rows as $role => $row) {
                MovementSignatureModel::updateOrCreate(
                    ['movement_document_id' => $document->id, 'role' => $role],
                    [...$row, 'signed_at' => now()],
                );
            }

            $document->status = MovementStatus::CONFIRMED;
            $document->save();
        }));

        return MovementDocumentModel::with(['movements.variant.genericProduct', 'movements.batch', 'warehouse', 'warehouseTo', 'user', 'signatures', 'assignedReceiver'])
            ->findOrFail($documentId);
    }

    private function assertPending(MovementDocumentModel $document): void
    {
        if ($document->status === MovementStatus::CANCELLED) {
            throw new \DomainException('El documento fue anulado.');
        }

        if ($document->status !== MovementStatus::PENDING_SIGNATURE) {
            throw new \DomainException('El documento ya fue confirmado.');
        }
    }

    /**
     * Combina las firmas recibidas con las ya guardadas en el comprobante.
     *
     * @param array<string, array{user_id: int|null}> $rows
     */
    private function assertBothSigners(MovementDocumentModel $document, array $rows): void
    {
        $signed = $document->signatures()->get()->keyBy('role');
        $userIds = [];

        foreach (['delivered_by' => 'quien entrega', 'received_by' => 'quien recibe'] as $role => $label) {
            if (! isset($rows[$role]) && ! $signed->has($role)) {
                throw new \DomainException("Falta la firma de {$label}.");
            }

            $userIds[$role] = isset($rows[$role]) ? $rows[$role]['user_id'] : $signed->get($role)->user_id;
        }

        if ($userIds['delivered_by'] !== null && (int) $userIds['delivered_by'] === (int) $userIds['received_by']) {
            throw new \DomainException('Quien recibe no puede ser la misma persona que entrega.');
        }
    }

    private function applyStockByType(\App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel $movement): void
    {
        match ($movement->movement_type->value ?? $movement->movement_type) {
            'exit'                 => $this->exitUseCase->applyStock($movement),
            'transfer'             => $this->transferUseCase->applyStock($movement),
            'adjustment'           => $this->adjustUseCase->applyStock($movement),
            'return'               => $this->returnUseCase->applyStock($movement),
            'expiration_write_off' => $this->writeOffUseCase->applyStock($movement),
            'loss'                 => $this->lossUseCase->applyStock($movement),
            default                => throw new \DomainException("Tipo '{$movement->movement_type}' no soporta confirmación por firma."),
        };
    }
}
