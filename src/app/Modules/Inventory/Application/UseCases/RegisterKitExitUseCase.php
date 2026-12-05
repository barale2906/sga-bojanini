<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Catalog\Domain\Enums\ProductType;
use App\Modules\Catalog\Domain\Services\KitExplosionService;
use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;
use App\Modules\Inventory\Domain\Events\StockMovementCreated;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Domain\Services\BatchLocationService;
use App\Modules\Inventory\Domain\Services\BatchNoteService;
use App\Modules\Inventory\Domain\Services\FEFOService;
use App\Modules\Inventory\Domain\Services\KitAvailabilityService;
use App\Modules\Inventory\Domain\Services\StockCalculator;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Persistence\Models\KitTransactionModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel;
use Illuminate\Support\Collection;

class RegisterKitExitUseCase
{
    public function __construct(
        private readonly KitExplosionService $kitExplosionService,
        private readonly FEFOService $fefoService,
        private readonly BatchLocationService $batchLocationService,
        private readonly BatchNoteService $batchNoteService,
        private readonly KitAvailabilityService $kitAvailabilityService,
        private readonly StockCalculator $stockCalculator,
    ) {}

    /**
     * Registra la salida de un kit dentro de un documento ya creado.
     * Llamado desde RegisterExitUseCase cuando el item es de tipo Kit.
     *
     * Las líneas siguen el estado del documento: si está pendiente de firma no
     * se toca el stock (lo aplica ConfirmMovementUseCase); si ya está
     * confirmado (salida a paciente) se descuenta de inmediato.
     *
     * @throws ProductNotFoundException
     * @throws \DomainException
     * @throws InsufficientStockException
     */
    public function executeForDocument(array $item, array $data, MovementDocumentModel $document): void
    {
        $quantityKits = (int) $item['quantity'];

        $generic = GenericProductModel::find($item['generic_product_id']);

        if ($generic === null) {
            throw new ProductNotFoundException("Producto genérico {$item['generic_product_id']} no encontrado.");
        }

        if ($generic->product_type !== ProductType::Kit->value) {
            throw new \DomainException('El producto no es un kit.');
        }

        $this->assertKitIsAvailable($generic, $data['warehouse_id'], $quantityKits);

        $kitTransaction = KitTransactionModel::create([
            'kit_generic_id' => $item['generic_product_id'],
            'warehouse_id'   => $data['warehouse_id'],
            'quantity_kits'  => $quantityKits,
            'user_id'        => $data['user_id'],
            'reason'         => $data['reason'] ?? null,
        ]);

        $components = $this->kitExplosionService->explode($item['generic_product_id'], $quantityKits);

        foreach ($components as $component) {
            $this->exitComponent($component, $kitTransaction, $data, $document, $generic->barcode ?? $generic->name, $item['notes'] ?? null);

            if (! $this->isPending($document)) {
                $this->checkReorderPoint($component['component_generic_id'], $data['warehouse_id']);
            }
        }
    }

    private function assertKitIsAvailable(GenericProductModel $generic, int $warehouseId, int $quantityKits): void
    {
        $available = $this->kitAvailabilityService->getAvailableKits($generic->id, $warehouseId);

        if ($available < $quantityKits) {
            throw new InsufficientStockException(
                "Stock de kit insuficiente. Se solicitan {$quantityKits} unidad(es) del kit "
                . "«{$generic->name}» pero el almacén solo puede proporcionar {$available}."
            );
        }
    }

    /**
     * @param array{component_generic_id: int, component_barcode: string, component_name: string, quantity_base: int} $component
     */
    private function exitComponent(
        array $component,
        KitTransactionModel $kitTransaction,
        array $data,
        MovementDocumentModel $document,
        string $kitRef,
        ?string $note = null,
    ): void {
        $selectedBatches = $this->fefoService->selectBatchesForGenericExit(
            $component['component_generic_id'],
            $data['warehouse_id'],
            $component['quantity_base'],
        );

        $isPending = $this->isPending($document);

        foreach ($selectedBatches as $selection) {
            $locationId = $this->batchLocationService->resolveSourceLocation(
                $selection['batch_id'],
                $data['warehouse_id'],
                empty($data['location_id']) ? null : (int) $data['location_id'],
            );

            if (! $isPending) {
                $this->batchLocationService->withdraw(
                    $selection['batch_id'],
                    $data['warehouse_id'],
                    $selection['quantity'],
                    $locationId,
                );

                $this->batchNoteService->append($selection['batch_id'], 'exit', $note, (int) $data['user_id'], $document->movement_date);
            }

            $movement = StockMovementModel::create([
                'movement_document_id' => $document->id,
                'warehouse_id'         => $data['warehouse_id'],
                'product_variant_id'   => $selection['product_variant_id'],
                'batch_id'             => $selection['batch_id'],
                'location_from_id'     => $locationId,
                'movement_type'        => 'exit',
                'quantity'             => -$selection['quantity'],
                'reason'               => $data['reason'] ?? "Salida kit {$kitRef}",
                // Pendiente: la nota se anota en el lote al confirmar.
                'item_notes'           => $isPending ? $note : null,
                'movement_date'        => $document->movement_date,
                'reference_type'       => 'kit_transaction',
                'reference_id'         => $kitTransaction->id,
                'cost_center_id'       => $data['cost_center_id'],
                'service_id'           => $data['service_id'] ?? null,
                'patient_document'     => $data['patient_document'] ?? null,
                'patient_external_id'  => $data['patient_external_id'] ?? null,
                'user_id'              => $data['user_id'],
                'status'               => $document->status->value,
            ]);

            if (! $isPending) {
                event(new StockMovementCreated(
                    movementId:       $movement->id,
                    productVariantId: $selection['product_variant_id'],
                    warehouseId:      $data['warehouse_id'],
                    movementType:     'exit',
                    quantity:         $selection['quantity'],
                ));
            }
        }
    }

    private function isPending(MovementDocumentModel $document): bool
    {
        return $document->status === MovementStatus::PENDING_SIGNATURE;
    }

    private function checkReorderPoint(int $componentGenericId, int $warehouseId): void
    {
        $generic = GenericProductModel::find($componentGenericId);

        if ($generic === null || $generic->reorder_point <= 0) {
            return;
        }

        $currentStock = $this->stockCalculator->getGenericStock($componentGenericId, $warehouseId);

        if ($currentStock <= $generic->reorder_point) {
            event(new StockBelowReorderPoint(
                genericProductId: $componentGenericId,
                warehouseId:      $warehouseId,
                currentStock:     $currentStock,
                reorderPoint:     $generic->reorder_point,
            ));
        }
    }
}
