<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Application\UseCases;

use App\Modules\Warehouse\Domain\Repositories\LocationRepositoryInterface;
use App\Modules\Warehouse\Domain\Repositories\WarehouseUsageRepositoryInterface;

class DeleteLocationUseCase
{
    public function __construct(
        private readonly LocationRepositoryInterface $repository,
        private readonly WarehouseUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Ubicación no encontrada.');
        }

        $this->usage->forLocation($id)->assertFree('la ubicación');

        $this->repository->delete($id);
    }
}
