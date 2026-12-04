<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\ValueObjects;

use App\Modules\Shared\Domain\Services\DeletionBlockers;

/** Quién referencia una presentación (caja, blíster…). */
class PresentationUsage
{
    public function __construct(
        public readonly int $children = 0,
        public readonly int $products = 0,
        public readonly bool $inOrders = false,
        public readonly int $supplierRelations = 0,
    ) {}

    /** @throws \DomainException si está en uso, con los motivos */
    public function assertFree(): void
    {
        DeletionBlockers::assertNone('la presentación', 'está en uso por', [
            DeletionBlockers::counted($this->children, 'presentación que depende de ella', 'presentaciones que dependen de ella'),
            DeletionBlockers::counted($this->products, 'producto', 'productos'),
            $this->inOrders ? 'órdenes de compra o gasto registradas' : null,
            DeletionBlockers::counted($this->supplierRelations, 'relación con un proveedor', 'relaciones con proveedores'),
        ]);
    }
}
