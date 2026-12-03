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
    ) {}

    /**
     * @param string $subject Qué se intenta eliminar, con artículo ("el almacén").
     *
     * @throws \DomainException si sigue en uso, con los motivos
     */
    public function assertFree(string $subject): void
    {
        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->hasStock ? 'existencias' : null,
            DeletionBlockers::counted($this->activeSensors, 'equipo de monitoreo activo', 'equipos de monitoreo activos'),
            DeletionBlockers::counted($this->pendingDocuments, 'comprobante pendiente de firma', 'comprobantes pendientes de firma'),
            DeletionBlockers::openOrders($this->openPurchaseOrders),
        ]);
    }
}
