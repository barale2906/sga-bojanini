<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Services;

use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;
use App\Modules\Shared\Application\Services\NotificationRecipientService;
use App\Modules\Shared\Infrastructure\Notifications\StockBelowReorderNotification;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Closure;

/**
 * Agrupa las alertas de stock bajo que genera una misma operación para enviar
 * UN solo aviso con todos los productos, en vez de uno por producto o lote.
 * Debe registrarse como `scoped` en el contenedor.
 */
class LowStockAlertDigest
{
    private int $depth = 0;

    /** @var array<string, StockBelowReorderPoint> Una por producto y almacén */
    private array $pending = [];

    public function __construct(
        private readonly NotificationRecipientService $recipients,
    ) {}

    /**
     * Ejecuta la operación reteniendo las alertas y las envía juntas al
     * terminar. Se puede anidar: solo envía el nivel más externo. Si la
     * operación falla, sus alertas se descartan. Envolver por fuera de la
     * transacción, para avisar solo de cambios ya confirmados.
     */
    public function batch(Closure $operation): mixed
    {
        $snapshot = $this->pending;
        $this->depth++;

        try {
            $result = $operation();
        } catch (\Throwable $e) {
            $this->pending = $snapshot;

            throw $e;
        } finally {
            $this->depth--;
        }

        if ($this->depth === 0) {
            // El inventario ya quedó confirmado: un fallo del correo no puede
            // hacer que la petición responda error e invite a repetir la salida.
            rescue(fn () => $this->flush());
        }

        return $result;
    }

    public function add(StockBelowReorderPoint $alert): void
    {
        // Si el producto se repite (varios lotes), vale el último stock calculado.
        $this->pending["{$alert->genericProductId}:{$alert->warehouseId}"] = $alert;

        if ($this->depth === 0) {
            $this->flush();
        }
    }

    private function flush(): void
    {
        $alerts = array_values($this->pending);
        $this->pending = [];

        if ($alerts === []) {
            return;
        }

        $products = GenericProductModel::findMany(array_column($alerts, 'genericProductId'))->keyBy('id');
        $warehouses = WarehouseModel::findMany(array_column($alerts, 'warehouseId'))->keyBy('id');

        $items = [];

        foreach ($alerts as $alert) {
            $product = $products->get($alert->genericProductId);

            if ($product === null) {
                continue;
            }

            $items[] = [
                'product_name'   => $product->name,
                'product_code'   => $product->barcode ?? '',
                'current_stock'  => $alert->currentStock,
                'reorder_point'  => $alert->reorderPoint,
                'warehouse_name' => $warehouses->get($alert->warehouseId)?->name ?? 'Almacén',
            ];
        }

        if ($items !== []) {
            $this->recipients->notifyByType('stock_below_reorder', new StockBelowReorderNotification($items));
        }
    }
}
