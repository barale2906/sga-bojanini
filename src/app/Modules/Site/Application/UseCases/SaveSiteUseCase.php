<?php

declare(strict_types=1);

namespace App\Modules\Site\Application\UseCases;

use App\Modules\Site\Application\DTOs\SiteData;
use App\Modules\Site\Domain\Entities\Site;
use App\Modules\Site\Domain\Repositories\SiteRepositoryInterface;

/** Crea (id null) o actualiza una sede. */
class SaveSiteUseCase
{
    public function __construct(
        private readonly SiteRepositoryInterface $repository,
    ) {}

    public function execute(?int $id, SiteData $data): Site
    {
        $name     = trim($data->name);
        $existing = $id === null ? null : ($this->repository->findById($id)
            ?? throw new \DomainException("Sede con id {$id} no encontrada."));

        $conflict = $this->repository->findByName($name);

        if ($conflict !== null && $conflict->getId() !== $id) {
            throw new \DomainException("Ya existe una sede con el nombre '{$name}'.");
        }

        // El nombre de una sede eliminada sigue ocupado: al crearla de nuevo
        // se restaura ese registro.
        $deletedId = $this->repository->findDeletedIdByName($name);

        if ($deletedId !== null && $id !== null) {
            throw new \DomainException("El nombre '{$name}' pertenece a una sede eliminada; use otro.");
        }

        return $this->repository->save(new Site(
            id:       $id ?? $deletedId,
            name:     $name,
            address:  $data->address,
            isActive: $data->isActive ?? $existing?->isActive() ?? true,
        ));
    }
}
