<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\UseCases;

use App\Modules\Catalog\Domain\Repositories\CatalogUsageRepositoryInterface;
use App\Modules\Catalog\Domain\Repositories\SupplierRepositoryInterface;

class DeleteSupplierUseCase
{
    public function __construct(
        private readonly SupplierRepositoryInterface $repository,
        private readonly CatalogUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Proveedor no encontrado.');
        }

        $this->usage->forSupplier($id)->assertFree('el proveedor', 'Desactívelo en su lugar.');

        $this->repository->delete($id);
    }
}
