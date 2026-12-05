<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Observers;

use App\Modules\Inventory\Domain\Services\StockCalculator;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel;

/**
 * Actualiza el resumen de stock cuando aparece o desaparece una reserva: una
 * línea que nace pendiente de firma o que deja de estarlo.
 */
class StockMovementReservationObserver
{
    public function __construct(
        private readonly StockCalculator $stockCalculator,
    ) {}

    public function created(StockMovementModel $movement): void
    {
        if ($movement->status === MovementStatus::PENDING_SIGNATURE) {
            $this->refresh($movement);
        }
    }

    public function updated(StockMovementModel $movement): void
    {
        if ($movement->wasChanged('status')) {
            $this->refresh($movement);
        }
    }

    private function refresh(StockMovementModel $movement): void
    {
        $this->stockCalculator->recalculateSummary((int) $movement->product_variant_id, (int) $movement->warehouse_id);
    }
}
