<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Domain\ValueObjects;

use App\Modules\Shared\Domain\Services\DeletionBlockers;

/** Lo que todavía usa un almacén, una zona o una ubicación y por eso impide eliminarlo. */
class WarehouseUsage
{
    public function __construct(
        public readonly bool $hasStock = false,
        public readonly int $activeSensors = 0,
        public readonly int $pendingDocuments = 0,
        public readonly int $openPurchaseOrders = 0,
        public readonly bool $hasMovements = false,
        public readonly int $sensors = 0,
        public readonly int $purchaseOrders = 0,
    ) {}

    /**
     * Primero se explica lo que está en operación; si no hay nada, lo que ya
     * quedó registrado y también impide eliminar.
     *
     * @param string      $subject Qué se intenta eliminar, con artículo ("el almacén").
     * @param string|null $advice  Qué hacer en lugar de eliminar, si solo queda historial.
     *
     * @throws \DomainException si está en uso o tiene registros, con los motivos
     */
    public function assertFree(string $subject, ?string $advice = null): void
    {
        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->hasStock ? 'existencias' : null,
            DeletionBlockers::counted($this->activeSensors, 'equipo de monitoreo activo', 'equipos de monitoreo activos'),
            DeletionBlockers::counted($this->pendingDocuments, 'comprobante pendiente de firma', 'comprobantes pendientes de firma'),
            DeletionBlockers::openOrders($this->openPurchaseOrders),
        ]);

        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->hasMovements ? 'historial de movimientos' : null,
            DeletionBlockers::counted($this->sensors, 'equipo de monitoreo registrado', 'equipos de monitoreo registrados'),
            DeletionBlockers::counted($this->purchaseOrders, 'orden de compra o gasto registrada', 'órdenes de compra o gasto registradas'),
        ], $advice);
    }
}
