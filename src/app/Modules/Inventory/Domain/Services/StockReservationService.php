<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stock apartado: lo que las líneas pendientes de firma van a retirar de un
 * almacén. El producto sigue en sus ubicaciones hasta que se firma, pero ningún
 * otro movimiento puede tomarlo.
 *
 * Se calcula a partir de las propias líneas, sin saldos paralelos que puedan
 * desincronizarse: al firmar o anular, la línea deja de estar pendiente y la
 * reserva desaparece sola.
 */
class StockReservationService
{
    public function reservedInWarehouse(int $batchId, int $warehouseId): float
    {
        return $this->sum($this->outgoing($warehouseId)->where('batch_id', $batchId));
    }

    /** Reserva sobre un lote en una ubicación de origen concreta. */
    public function reservedInLocation(int $batchId, int $warehouseId, int $locationId): float
    {
        return $this->sum(
            $this->outgoing($warehouseId)->where('batch_id', $batchId)->where('location_from_id', $locationId),
        );
    }

    /**
     * @param  int[]  $batchIds
     * @return array<int, float> reserva por lote (solo los que tienen alguna)
     */
    public function reservedByBatch(array $batchIds, int $warehouseId, bool $lock = false): array
    {
        if ($batchIds === []) {
            return [];
        }

        return $this->outgoing($warehouseId)
            ->whereIn('batch_id', $batchIds)
            // Lectura con bloqueo: ve las reservas recién confirmadas por otra petición.
            ->when($lock, fn (Builder $query) => $query->sharedLock())
            ->get(['batch_id', 'quantity'])
            ->groupBy('batch_id')
            ->map(fn ($lines) => round((float) $lines->sum(fn ($line) => abs((float) $line->quantity)), 3))
            ->all();
    }

    /** Reserva de una variante en un almacén sobre lotes vigentes (para el resumen de stock). */
    public function reservedForVariant(int $productVariantId, int $warehouseId): float
    {
        return $this->sum(
            $this->outgoing($warehouseId)
                ->where('product_variant_id', $productVariantId)
                ->whereIn('batch_id', DB::table('batches')
                    ->where('status', 'active')
                    ->whereDate('expiration_date', '>=', Carbon::today())
                    ->select('id')),
        );
    }

    /** Líneas pendientes que retiran stock del almacén (los traslados se guardan en positivo). */
    private function outgoing(int $warehouseId): Builder
    {
        return DB::table('stock_movements')
            ->where('status', MovementStatus::PENDING_SIGNATURE->value)
            ->where('warehouse_id', $warehouseId)
            ->where(fn (Builder $query) => $query->where('movement_type', 'transfer')->orWhere('quantity', '<', 0));
    }

    private function sum(Builder $query): float
    {
        return round((float) $query->sum(DB::raw('ABS(quantity)')), 3);
    }
}
