<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Application\UseCases;

use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalRecordModel;
use App\Modules\Purchasing\Domain\Services\ApprovalEngine;
use App\Modules\Shared\Domain\Services\DeletionBlockers;
use App\Modules\Purchasing\Domain\Enums\PurchaseOrderStatus;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\PurchaseOrderModel;

class DeletePurchaseOrderUseCase
{
    public function execute(int $orderId): void
    {
        $order = PurchaseOrderModel::findOrFail($orderId);

        if ($order->status !== PurchaseOrderStatus::Draft->value) {
            throw new \DomainException('Solo se pueden eliminar órdenes en estado borrador.');
        }

        DeletionBlockers::assertNone('la orden', 'tiene', [
            $order->payments()->exists() ? 'pagos registrados' : null,
            ApprovalRecordModel::where('approvable_type', ApprovalEngine::ENTITY_PURCHASE_ORDER)
                ->where('approvable_id', $order->id)
                ->exists() ? 'aprobaciones registradas' : null,
        ]);

        $order->delete();
    }
}
