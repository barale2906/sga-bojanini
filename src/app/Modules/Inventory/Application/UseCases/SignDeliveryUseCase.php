<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Auth\Application\DTOs\SignerInput;
use App\Modules\Auth\Application\Services\SignerSnapshotResolver;
use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Notifications\ReceptionSignatureRequestedNotification;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementSignatureModel;
use Illuminate\Support\Facades\DB;

/**
 * Deja un comprobante listo para que otra persona firme la recepción: guarda la
 * firma de quien entrega, asigna quién recibe y le avisa. El comprobante sigue
 * pendiente y su stock apartado hasta que llegue la segunda firma.
 *
 * Volver a ejecutarlo reasigna el receptor.
 */
class SignDeliveryUseCase
{
    public function __construct(
        private readonly SignerSnapshotResolver $signerResolver,
    ) {}

    /** @throws \DomainException si no está pendiente o el receptor no es válido */
    public function execute(int $documentId, int $receiverId, SignerInput $delivered, int $actingUserId): MovementDocumentModel
    {
        $receiver = UserModel::where('is_active', true)->find($receiverId)
            ?? throw new \DomainException('El usuario que recibe no existe o está inactivo.');

        $row = $this->signerResolver->resolve($delivered, $actingUserId, 'delivered_by.pin');

        if ((int) $receiver->id === $actingUserId || (int) $receiver->id === (int) ($row['user_id'] ?? 0)) {
            throw new \DomainException('Quien recibe no puede ser la misma persona que entrega.');
        }

        $document = DB::transaction(function () use ($documentId, $receiver, $row) {
            $document = MovementDocumentModel::lockForUpdate()->findOrFail($documentId);

            if ($document->status !== MovementStatus::PENDING_SIGNATURE) {
                throw new \DomainException('Solo se pueden preparar documentos pendientes de firma.');
            }

            if ($document->movements()->doesntExist()) {
                throw new \DomainException('El comprobante no tiene líneas: debe anularse.');
            }

            MovementSignatureModel::updateOrCreate(
                ['movement_document_id' => $document->id, 'role' => 'delivered_by'],
                [...$row, 'signed_at' => now()],
            );

            $document->update(['assigned_receiver_id' => $receiver->id]);

            return $document;
        });

        // Un fallo de correo o push no puede deshacer la firma ya registrada.
        rescue(fn () => $receiver->notify(new ReceptionSignatureRequestedNotification(
            $document->id,
            $document->document_number,
            (string) $document->warehouse?->name,
        )));

        return $document->load(['movements.variant.genericProduct', 'movements.batch', 'warehouse', 'warehouseTo', 'user', 'costCenter', 'signatures', 'assignedReceiver']);
    }
}
