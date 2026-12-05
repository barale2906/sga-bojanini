<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Domain\Services\BatchLocationService;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel;
use Illuminate\Support\Facades\DB;

/**
 * Anula un comprobante pendiente de firma. El registro se conserva completo
 * (líneas, firmas, quién anuló, cuándo y por qué) y lo apartado vuelve a quedar
 * disponible.
 *
 * Las líneas pendientes no han tocado stock. Los comprobantes antiguos con kits
 * sí tienen líneas ya descontadas: antes de anularlas se devuelve la cantidad
 * al mismo lote y ubicación.
 */
class CancelPendingDocumentUseCase
{
    public function __construct(
        private readonly BatchLocationService $batchLocationService,
    ) {}

    /** @throws \DomainException si el documento no está pendiente de firma */
    public function execute(int $documentId, int $userId, string $reason): MovementDocumentModel
    {
        return DB::transaction(function () use ($documentId, $userId, $reason) {
            $document = MovementDocumentModel::lockForUpdate()->findOrFail($documentId);

            if ($document->status !== MovementStatus::PENDING_SIGNATURE) {
                throw new \DomainException('Solo se pueden anular documentos pendientes de firma.');
            }

            foreach ($document->movements()->get() as $line) {
                if ($line->status === MovementStatus::CONFIRMED) {
                    $this->restoreStock($line);
                }

                // El cambio de estado libera la reserva y actualiza el resumen de stock.
                $line->status = MovementStatus::CANCELLED;
                $line->save();
            }

            $document->update([
                'status'        => MovementStatus::CANCELLED->value,
                'cancelled_by'  => $userId,
                'cancelled_at'  => now(),
                'cancel_reason' => $reason,
            ]);

            return $document;
        });
    }

    /** Solo las salidas de kit dejaban líneas ya descontadas en un documento pendiente. */
    private function restoreStock(StockMovementModel $line): void
    {
        if ($line->reference_type !== 'kit_transaction' || $line->batch_id === null || $line->location_from_id === null) {
            throw new \DomainException('El comprobante tiene líneas ya aplicadas que no se pueden revertir automáticamente.');
        }

        $this->batchLocationService->deposit(
            (int) $line->batch_id,
            (int) $line->warehouse_id,
            (int) $line->location_from_id,
            abs((float) $line->quantity),
        );
    }
}
