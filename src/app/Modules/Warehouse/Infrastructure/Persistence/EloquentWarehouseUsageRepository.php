<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Infrastructure\Persistence;

use App\Modules\Shared\Infrastructure\Persistence\References;
use App\Modules\Purchasing\Domain\Enums\PurchaseOrderStatus;
use App\Modules\Warehouse\Domain\Repositories\WarehouseUsageRepositoryInterface;
use App\Modules\Warehouse\Domain\ValueObjects\WarehouseUsage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EloquentWarehouseUsageRepository implements WarehouseUsageRepositoryInterface
{
    public function forWarehouse(int $warehouseId): WarehouseUsage
    {
        $summaryStock = DB::table('stock_summaries')
            ->where('warehouse_id', $warehouseId)
            ->where('total_quantity', '>', 0)
            ->exists();

        return new WarehouseUsage(
            hasStock: $summaryStock || $this->locationStock()->where('z.warehouse_id', $warehouseId)->exists(),
            activeSensors: $this->activeSensors()->where('z.warehouse_id', $warehouseId)->count(),
            pendingDocuments: DB::table('movement_documents')
                ->where('status', 'pending_signature')
                ->where(fn (Builder $query) => $query
                    ->where('warehouse_id', $warehouseId)
                    ->orWhere('warehouse_to_id', $warehouseId))
                ->count(),
            openPurchaseOrders: DB::table('purchase_orders')
                ->where('warehouse_id', $warehouseId)
                ->whereIn('status', PurchaseOrderStatus::unfinishedValues())
                ->count(),
            hasMovements: References::exists([
                'movement_documents' => ['warehouse_id', 'warehouse_to_id'],
                'stock_movements' => ['warehouse_id', 'warehouse_to_id'],
                'kit_transactions' => ['warehouse_id'],
            ], [$warehouseId]),
            sensors: $this->sensors()->where('z.warehouse_id', $warehouseId)->count(),
            purchaseOrders: DB::table('purchase_orders')->where('warehouse_id', $warehouseId)->count(),
        );
    }

    public function forZone(int $zoneId): WarehouseUsage
    {
        return new WarehouseUsage(
            hasStock: $this->locationStock()->where('l.zone_id', $zoneId)->exists(),
            activeSensors: $this->activeSensors()->where('z.id', $zoneId)->count(),
            hasMovements: $this->movedThrough(DB::table('locations')->where('zone_id', $zoneId)->pluck('id')->all()),
            sensors: $this->sensors()->where('z.id', $zoneId)->count(),
        );
    }

    public function forLocation(int $locationId): WarehouseUsage
    {
        return new WarehouseUsage(
            hasStock: $this->locationStock()->where('l.id', $locationId)->exists(),
            hasMovements: $this->movedThrough([$locationId]),
        );
    }

    /** Saldos en ubicaciones vigentes, sea cual sea el estado del lote (un vencido sigue ahí). */
    private function locationStock(): Builder
    {
        return DB::table('batch_location as bl')
            ->join('locations as l', 'bl.location_id', '=', 'l.id')
            ->join('zones as z', 'l.zone_id', '=', 'z.id')
            ->where('bl.quantity', '>', 0)
            ->whereNull('l.deleted_at')
            ->whereNull('z.deleted_at');
    }

    private function activeSensors(): Builder
    {
        return $this->sensors()->where('s.is_active', true)->whereNull('z.deleted_at');
    }

    /** Equipos activos o no: sus lecturas y certificados siguen ligados a la zona. */
    private function sensors(): Builder
    {
        return DB::table('sensors as s')->join('zones as z', 's.zone_id', '=', 'z.id');
    }

    /** @param array<int, int> $locationIds */
    private function movedThrough(array $locationIds): bool
    {
        return References::exists(['stock_movements' => ['location_from_id', 'location_to_id']], $locationIds);
    }
}
