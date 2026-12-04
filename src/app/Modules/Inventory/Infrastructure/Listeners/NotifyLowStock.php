<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Listeners;

use App\Modules\Inventory\Application\Services\LowStockAlertDigest;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;

class NotifyLowStock
{
    public function __construct(
        private readonly LowStockAlertDigest $digest,
    ) {}

    public function handle(StockBelowReorderPoint $event): void
    {
        $this->digest->add($event);
    }
}
