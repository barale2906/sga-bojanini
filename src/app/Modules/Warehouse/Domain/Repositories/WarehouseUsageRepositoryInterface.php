<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Domain\Repositories;

use App\Modules\Warehouse\Domain\ValueObjects\WarehouseUsage;

/** Consulta qué sigue usando la estructura física antes de eliminarla. */
interface WarehouseUsageRepositoryInterface
{
    public function forWarehouse(int $warehouseId): WarehouseUsage;

    public function forZone(int $zoneId): WarehouseUsage;

    public function forLocation(int $locationId): WarehouseUsage;
}
