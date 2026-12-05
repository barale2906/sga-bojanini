<?php

declare(strict_types=1);

namespace App\Modules\Site\Domain\ValueObjects;

/** Registros vigentes que dependen de una sede. */
readonly class SiteUsage
{
    public function __construct(
        public int $warehouses = 0,
        public int $assets = 0,
        public int $places = 0,
    ) {}

    /** Motivo por el que la sede no puede eliminarse; `null` si puede. */
    public function blockingReason(): ?string
    {
        return match (true) {
            $this->warehouses > 0 => "tiene {$this->warehouses} almacén(es). Reasígnelos o desactive la sede.",
            $this->assets > 0     => "tiene {$this->assets} activo(s). Trasládelos o desactive la sede.",
            $this->places > 0     => 'tiene sitios. Elimínelos o desactive la sede.',
            default               => null,
        };
    }
}
