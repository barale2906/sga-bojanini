<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Application\Services\LowStockAlertDigest;
use App\Modules\Inventory\Application\Services\MovementTimestamp;
use App\Modules\Catalog\Domain\Enums\ProductType;
use App\Modules\Catalog\Infrastructure\Persistence\Models\GenericProductModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\CostCenterModel;
use App\Modules\Inventory\Domain\Events\StockBelowReorderPoint;
use App\Modules\Inventory\Domain\Events\StockMovementCreated;
use App\Modules\Inventory\Domain\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Domain\Services\BatchLocationService;
use App\Modules\Inventory\Domain\Services\BatchNoteService;
use App\Modules\Inventory\Domain\Services\DocumentNumberGenerator;
use App\Modules\Inventory\Domain\Services\FEFOService;
use App\Modules\Inventory\Domain\Services\StockCalculator;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Domain\ValueObjects\MovementType;
use App\Modules\Inventory\Infrastructure\Persistence\Models\BatchModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Inventory\Infrastructure\Persistence\Models\StockMovementModel;
use Illuminate\Support\Facades\DB;

class RegisterExitUseCase
{
    public function __construct(
        private readonly FEFOService $fefoService,
        private readonly StockCalculator $stockCalculator,
        private readonly RegisterKitExitUseCase $registerKitExitUseCase,
        private readonly BatchLocationService $batchLocationService,
        private readonly BatchNoteService $batchNoteService,
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly LowStockAlertDigest $lowStockDigest,
    ) {}

    /**
     * Procesa una salida con uno o más productos.
     * $data['items'] = [['generic_product_id'=>, 'quantity'=>, 'location_id'=>?], ...]
     *
     * @return MovementDocumentModel
     */
    public function execute(array $data): MovementDocumentModel
    {
        $this->validateCostCenter($data);

        $isPatientExit = ! empty($data['patient_document']);
        $requiresSignature = MovementType::EXIT->requiresSignature($isPatientExit);

        return $this->lowStockDigest->batch(fn () => DB::transaction(function () use ($data, $requiresSignature) {
            $document = MovementDocumentModel::create([
                'document_number'     => $this->numberGenerator->next('exit'),
                'document_type'       => 'exit',
                'warehouse_id'        => $data['warehouse_id'],
                'movement_date'       => MovementTimestamp::resolve($data['movement_date'] ?? null),
                'cost_center_id'      => $data['cost_center_id'],
                'service_id'          => $data['service_id'] ?? null,
                'patient_document'    => $data['patient_document'] ?? null,
                'patient_external_id' => $data['patient_external_id'] ?? null,
                'reason'              => $data['reason'] ?? null,
                'user_id'             => $data['user_id'],
                'status'              => $requiresSignature
                    ? MovementStatus::PENDING_SIGNATURE->value
                    : MovementStatus::CONFIRMED->value,
            ]);

            foreach ($data['items'] as $item) {
                $generic = GenericProductModel::find($item['generic_product_id']);

                if ($generic === null) {
                    throw new ProductNotFoundException("Producto genérico {$item['generic_product_id']} no encontrado.");
                }

                if ($generic->product_type === ProductType::Kit->value) {
                    $this->registerKitExitUseCase->executeForDocument($item, $data, $document);
                } elseif ($requiresSignature) {
                    $this->createPendingLines($item, $data, $document);
                } else {
                    $this->applyStockAndCreateLines($item, $data, $document, $generic);
                }
            }

            return $document->load(['movements.variant.genericProduct', 'movements.batch', 'warehouse', 'costCenter', 'medicalService', 'user', 'signatures']);
        }));
    }

    /** Crea líneas pendientes de firma (sin modificar stock). */
    private function createPendingLines(array $item, array $data, MovementDocumentModel $document): void
    {
        $selectedBatches = $this->resolveSelectionsForItem($item, $data['warehouse_id']);

        foreach ($selectedBatches as $selection) {
            StockMovementModel::create([
                'movement_document_id' => $document->id,
                'warehouse_id'         => $data['warehouse_id'],
                'product_variant_id'   => $selection['product_variant_id'],
                'batch_id'             => $selection['batch_id'],
                'location_from_id'     => $this->sourceLocation($selection['batch_id'], $data['warehouse_id'], $item),
                'movement_type'        => 'exit',
                'quantity'             => -$selection['quantity'],
                'reason'               => $data['reason'] ?? null,
                'item_notes'           => $item['notes'] ?? null,
                'movement_date'        => $document->movement_date,
                'cost_center_id'       => $data['cost_center_id'],
                'service_id'           => $data['service_id'] ?? null,
                'patient_document'     => $data['patient_document'] ?? null,
                'patient_external_id'  => $data['patient_external_id'] ?? null,
                'user_id'              => $data['user_id'],
                'status'               => MovementStatus::PENDING_SIGNATURE->value,
            ]);
        }
    }

    /** Aplica stock y crea líneas de forma directa (entrega a centro de costo interno). */
    private function applyStockAndCreateLines(array $item, array $data, MovementDocumentModel $document, GenericProductModel $generic): void
    {
        $selectedBatches = $this->resolveSelectionsForItem($item, $data['warehouse_id']);

        foreach ($selectedBatches as $selection) {
            $locationId = $this->sourceLocation($selection['batch_id'], $data['warehouse_id'], $item);

            $this->batchLocationService->withdraw(
                $selection['batch_id'],
                $data['warehouse_id'],
                $selection['quantity'],
                $locationId,
            );

            $this->batchNoteService->append($selection['batch_id'], 'exit', $item['notes'] ?? null, (int) $data['user_id'], $document->movement_date);

            $movement = StockMovementModel::create([
                'movement_document_id' => $document->id,
                'warehouse_id'         => $data['warehouse_id'],
                'product_variant_id'   => $selection['product_variant_id'],
                'batch_id'             => $selection['batch_id'],
                'location_from_id'     => $locationId,
                'movement_type'        => 'exit',
                'quantity'             => -$selection['quantity'],
                'reason'               => $data['reason'] ?? null,
                'movement_date'        => $document->movement_date,
                'cost_center_id'       => $data['cost_center_id'],
                'service_id'           => $data['service_id'] ?? null,
                'patient_document'     => $data['patient_document'] ?? null,
                'patient_external_id'  => $data['patient_external_id'] ?? null,
                'user_id'              => $data['user_id'],
                'status'               => MovementStatus::CONFIRMED->value,
            ]);

            event(new StockMovementCreated(
                movementId:       $movement->id,
                productVariantId: $selection['product_variant_id'],
                warehouseId:      $data['warehouse_id'],
                movementType:     'exit',
                quantity:         $selection['quantity'],
            ));
        }

        $currentStock = $this->stockCalculator->getGenericStock($item['generic_product_id'], $data['warehouse_id']);

        if ($generic->reorder_point > 0 && $currentStock <= $generic->reorder_point) {
            event(new StockBelowReorderPoint(
                genericProductId: $item['generic_product_id'],
                warehouseId:      $data['warehouse_id'],
                currentStock:     $currentStock,
                reorderPoint:     $generic->reorder_point,
            ));
        }
    }

    /**
     * Si el ítem trae `batch_id` explícito lo usa directamente (validando pertenencia
     * al genérico, vigencia y stock suficiente en el almacén). Si no, delega al FEFO
     * automático.
     *
     * @return array<int, array{batch_id:int, product_variant_id:int, lot_number:string, quantity:float, expiration_date:string}>
     */
    private function resolveSelectionsForItem(array $item, int $warehouseId): array
    {
        if (! empty($item['batch_id'])) {
            return $this->selectSpecificBatch($item, $warehouseId);
        }

        return $this->fefoService->selectBatchesForGenericExit(
            $item['generic_product_id'],
            $warehouseId,
            (float) $item['quantity'],
        );
    }

    /**
     * La ubicación de origen la decide el sistema según dónde está guardado el
     * lote en el almacén; la enviada por el cliente es solo una sugerencia y se
     * descarta si es de otro almacén o no tiene stock del lote.
     */
    private function sourceLocation(int $batchId, int $warehouseId, array $item): ?int
    {
        $suggested = empty($item['location_id']) ? null : (int) $item['location_id'];

        return $this->batchLocationService->resolveSourceLocation($batchId, $warehouseId, $suggested);
    }

    /**
     * Valida y devuelve la selección para un lote explícito enviado por el frontend.
     * El lote debe pertenecer al genérico indicado, estar vigente y tener stock
     * suficiente en el almacén.
     *
     * @return array<int, array{batch_id:int, product_variant_id:int, lot_number:string, quantity:float, expiration_date:string}>
     */
    private function selectSpecificBatch(array $item, int $warehouseId): array
    {
        $batch = BatchModel::findOrFail((int) $item['batch_id']);

        $genericId = DB::table('product_variants')
            ->where('id', $batch->product_variant_id)
            ->value('generic_product_id');

        if ((int) $genericId !== (int) $item['generic_product_id']) {
            throw new \DomainException(
                "El lote '{$batch->lot_number}' no corresponde al producto indicado."
            );
        }

        return $this->fefoService->selectSpecificBatch($batch, $warehouseId, (float) $item['quantity']);
    }

    /** Aplica el stock de todas las líneas de un documento confirmado. Llamado desde ConfirmMovementUseCase. */
    public function applyStock(StockMovementModel $movement): void
    {
        DB::transaction(function () use ($movement) {
            $quantity = abs($movement->quantity);

            // El lote pudo vencer mientras el documento esperaba la firma.
            $this->fefoService->assertNotExpired(BatchModel::findOrFail($movement->batch_id));

            $this->batchLocationService->withdraw(
                $movement->batch_id,
                $movement->warehouse_id,
                $quantity,
                $movement->location_from_id,
            );

            event(new StockMovementCreated(
                movementId:       $movement->id,
                productVariantId: $movement->product_variant_id,
                warehouseId:      $movement->warehouse_id,
                movementType:     'exit',
                quantity:         $quantity,
            ));

            $variant   = $movement->variant;
            $genericId = $variant->generic_product_id;
            $generic   = GenericProductModel::find($genericId);

            if ($generic && $generic->reorder_point > 0) {
                $currentStock = $this->stockCalculator->getGenericStock($genericId, $movement->warehouse_id);

                if ($currentStock <= $generic->reorder_point) {
                    event(new StockBelowReorderPoint(
                        genericProductId: $genericId,
                        warehouseId:      $movement->warehouse_id,
                        currentStock:     $currentStock,
                        reorderPoint:     $generic->reorder_point,
                    ));
                }
            }
        });
    }

    private function validateCostCenter(array $data): void
    {
        $costCenterId = $data['cost_center_id'] ?? null;

        if (empty($costCenterId)) {
            // Las órdenes de servicio de paciente no manejan centro de costo.
            if (! empty($data['patient_external_id'])) {
                return;
            }

            throw new \DomainException('El centro de costo es obligatorio para registrar una salida de inventario.');
        }

        $costCenter = CostCenterModel::find($costCenterId);

        if ($costCenter === null || ! $costCenter->is_active) {
            throw new \DomainException('El centro de costo no existe o está inactivo.');
        }

        if ($costCenter->type === 'external') {
            if (empty($data['service_id'])) {
                throw new \DomainException('El servicio médico es obligatorio para salidas con centro de costo externo (pacientes).');
            }

            if (empty($data['patient_document'])) {
                throw new \DomainException('El número de documento del paciente es obligatorio para salidas con centro de costo externo.');
            }

            if (empty($data['patient_external_id'])) {
                throw new \DomainException('El ID del paciente en el sistema externo es obligatorio para salidas con centro de costo externo.');
            }
        }
    }
}
