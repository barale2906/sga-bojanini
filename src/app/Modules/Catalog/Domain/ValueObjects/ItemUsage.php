<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\ValueObjects;

use App\Modules\Shared\Domain\Services\DeletionBlockers;

/** Lo que mantiene en operación, o tiene registrado, un producto, una variante o un proveedor. */
class ItemUsage
{
    public function __construct(
        public readonly bool $hasStock = false,
        public readonly int $kits = 0,
        public readonly int $openPurchaseOrders = 0,
        public readonly ?string $history = null,
        public readonly int $variants = 0,
        public readonly int $linkedVariants = 0,
        public readonly int $linkedSuppliers = 0,
        public readonly int $sanitaryRegistrations = 0,
    ) {}

    /**
     * Primero se explica lo que está en operación; si no hay nada, lo que ya
     * quedó registrado y también impide eliminar.
     *
     * @param string|null $advice Qué hacer en lugar de eliminar, si solo quedan registros.
     *
     * @throws \DomainException si está en uso o tiene registros, con los motivos
     */
    public function assertFree(string $subject, ?string $advice = null): void
    {
        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->hasStock ? 'existencias' : null,
            DeletionBlockers::counted($this->kits, 'kit que lo incluye', 'kits que lo incluyen'),
            DeletionBlockers::openOrders($this->openPurchaseOrders),
        ]);

        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->history,
            DeletionBlockers::counted($this->variants, 'variante', 'variantes'),
            DeletionBlockers::counted($this->linkedVariants, 'variante asociada', 'variantes asociadas'),
            DeletionBlockers::counted($this->linkedSuppliers, 'proveedor asociado', 'proveedores asociados'),
            DeletionBlockers::counted($this->sanitaryRegistrations, 'registro sanitario', 'registros sanitarios'),
        ], $advice);
    }
}
