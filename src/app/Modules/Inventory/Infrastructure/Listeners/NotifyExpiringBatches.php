<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Listeners;

use App\Modules\Inventory\Domain\Events\BatchesExpiringSoon;
use App\Modules\Inventory\Infrastructure\Persistence\Models\BatchModel;
use App\Modules\Shared\Application\Services\NotificationRecipientService;
use App\Modules\Shared\Infrastructure\Notifications\BatchExpiringSoonNotification;
use Illuminate\Support\Facades\DB;

class NotifyExpiringBatches
{
    public function __construct(
        private readonly NotificationRecipientService $notificationService,
    ) {}

    public function handle(BatchesExpiringSoon $event): void
    {
        $batchIds = array_column($event->batches, 'batch_id');
        $batches = BatchModel::with('variant.genericProduct')->findMany($batchIds)->keyBy('id');
        $warehouses = $this->warehouseNames($batchIds);

        $items = [];

        foreach ($event->batches as $expiring) {
            $batch = $batches->get($expiring['batch_id']);

            if ($batch === null) {
                continue;
            }

            $items[] = [
                'product_name'      => $batch->variant?->genericProduct?->name ?? 'Producto',
                'batch_number'      => $expiring['lot_number'],
                'expiry_date'       => $expiring['expiration_date'],
                'days_until_expiry' => $expiring['days_until_expiry'],
                'quantity'          => $batch->quantity_available,
                'warehouses'        => $warehouses[$batch->id] ?? 'sin ubicación',
            ];
        }

        if ($items === []) {
            return;
        }

        $this->notificationService->notifyByType('batch_expiring_soon', new BatchExpiringSoonNotification($items));
    }

    /**
     * @param  int[]  $batchIds
     * @return array<int, string> Almacenes con existencias de cada lote
     */
    private function warehouseNames(array $batchIds): array
    {
        return DB::table('batch_location')
            ->join('locations', 'batch_location.location_id', '=', 'locations.id')
            ->join('zones', 'locations.zone_id', '=', 'zones.id')
            ->join('warehouses', 'zones.warehouse_id', '=', 'warehouses.id')
            ->whereIn('batch_location.batch_id', $batchIds)
            ->where('batch_location.quantity', '>', 0)
            ->distinct()
            ->orderBy('warehouses.name')
            ->get(['batch_location.batch_id', 'warehouses.name'])
            ->groupBy('batch_id')
            ->map(fn ($rows) => $rows->pluck('name')->implode(', '))
            ->all();
    }
}
