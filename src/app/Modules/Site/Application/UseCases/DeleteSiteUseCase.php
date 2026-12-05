<?php

declare(strict_types=1);

namespace App\Modules\Site\Application\UseCases;

use App\Modules\Site\Domain\Repositories\SiteRepositoryInterface;

class DeleteSiteUseCase
{
    public function __construct(
        private readonly SiteRepositoryInterface $repository,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException("Sede con id {$id} no encontrada.");
        }

        $reason = $this->repository->usage($id)->blockingReason();

        if ($reason !== null) {
            throw new \DomainException("No se puede eliminar la sede porque {$reason}");
        }

        $this->repository->delete($id);
    }
}
