<?php

declare(strict_types=1);

namespace App\Modules\Site\Domain\Entities;

/** Sede o edificio de la institución; agrupa almacenes y activos. */
class Site
{
    public function __construct(
        private ?int $id,
        private string $name,
        private ?string $address = null,
        private bool $isActive = true,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
}
