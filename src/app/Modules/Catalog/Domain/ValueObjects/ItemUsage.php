<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\ValueObjects;

use App\Modules\Shared\Domain\Services\DeletionBlockers;

/** Lo que mantiene en operación a un producto, una variante o un proveedor. */
class ItemUsage
{
    public function __construct(
        public readonly bool $hasStock = false,
        public readonly int $kits = 0,
        public readonly int $openPurchaseOrders = 0,
    ) {}

    /** @throws \DomainException si está en uso, con los motivos */
    public function assertFree(string $subject): void
    {
        DeletionBlockers::assertNone($subject, 'tiene', [
            $this->hasStock ? 'existencias' : null,
            DeletionBlockers::counted($this->kits, 'kit que lo incluye', 'kits que lo incluyen'),
            DeletionBlockers::openOrders($this->openPurchaseOrders),
        ]);
    }
}
