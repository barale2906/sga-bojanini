<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Infrastructure\Persistence;

use App\Modules\Warehouse\Domain\Repositories\WarehouseUsageRepositoryInterface;
use App\Modules\Warehouse\Domain\ValueObjects\WarehouseUsage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EloquentWarehouseUsageRepository implements WarehouseUsageRepositoryInterface
{
    /** Estados en los que una orden todavía espera algo del almacén. */
    private const OPEN_ORDER_STATUSES = ['draft', 'pending_approval', 'approved', 'sent', 'partially_received'];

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
                ->whereIn('status', self::OPEN_ORDER_STATUSES)
                ->count(),
        );
    }

    public function forZone(int $zoneId): WarehouseUsage
    {
        return new WarehouseUsage(
            hasStock: $this->locationStock()->where('l.zone_id', $zoneId)->exists(),
            activeSensors: $this->activeSensors()->where('z.id', $zoneId)->count(),
        );
    }

    public function forLocation(int $locationId): WarehouseUsage
    {
        return new WarehouseUsage(
            hasStock: $this->locationStock()->where('l.id', $locationId)->exists(),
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
        return DB::table('sensors as s')
            ->join('zones as z', 's.zone_id', '=', 'z.id')
            ->where('s.is_active', true)
            ->whereNull('z.deleted_at');
    }
}
