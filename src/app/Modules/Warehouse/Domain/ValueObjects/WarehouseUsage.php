<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Domain\ValueObjects;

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
        $reasons = array_values(array_filter([
            $this->hasStock ? 'existencias' : null,
            $this->count($this->activeSensors, 'equipo de monitoreo activo', 'equipos de monitoreo activos'),
            $this->count($this->pendingDocuments, 'comprobante pendiente de firma', 'comprobantes pendientes de firma'),
            $this->count($this->openPurchaseOrders, 'orden de compra o gasto sin terminar', 'órdenes de compra o gasto sin terminar'),
        ]));

        if ($reasons === []) {
            return;
        }

        $last = array_pop($reasons);
        $list = $reasons === [] ? $last : implode(', ', $reasons)." y {$last}";

        throw new \DomainException("No se puede eliminar {$subject} porque tiene {$list}.");
    }

    private function count(int $total, string $singular, string $plural): ?string
    {
        return match (true) {
            $total === 0 => null,
            $total === 1 => "1 {$singular}",
            default => "{$total} {$plural}",
        };
    }
}
