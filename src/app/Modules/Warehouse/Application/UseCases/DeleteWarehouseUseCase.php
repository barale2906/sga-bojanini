<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Application\UseCases;

use App\Modules\Warehouse\Domain\Repositories\WarehouseRepositoryInterface;
use App\Modules\Warehouse\Domain\Repositories\WarehouseUsageRepositoryInterface;

class DeleteWarehouseUseCase
{
    public function __construct(
        private readonly WarehouseRepositoryInterface $repository,
        private readonly WarehouseUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Almacén no encontrado.');
        }

        $this->usage->forWarehouse($id)->assertFree('el almacén', 'Desactívelo en su lugar.');

        $this->repository->delete($id);
    }
}
