<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\ValueObjects;

use App\Modules\Shared\Domain\Services\DeletionBlockers;

/** Quién referencia una categoría, una unidad de medida o una clasificación. */
class ReferenceUsage
{
    public function __construct(
        public readonly int $products = 0,
        public readonly int $deletedProducts = 0,
        public readonly int $presentations = 0,
        public readonly int $subcategories = 0,
    ) {}

    /** @throws \DomainException si está en uso, con los motivos */
    public function assertFree(string $subject): void
    {
        $reasons = [
            DeletionBlockers::counted($this->products, 'producto', 'productos'),
            DeletionBlockers::counted($this->presentations, 'presentación', 'presentaciones'),
            DeletionBlockers::counted($this->subcategories, 'subcategoría', 'subcategorías'),
        ];

        // Solo se mencionan los eliminados cuando son el único rastro visible.
        if ($this->products === 0 && $this->deletedProducts > 0) {
            $reasons[] = 'productos ya eliminados que se conservan en el historial';
        }

        DeletionBlockers::assertNone($subject, 'está en uso por', $reasons);
    }
}
