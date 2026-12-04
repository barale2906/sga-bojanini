<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\UseCases;

use App\Modules\Catalog\Domain\Repositories\CatalogUsageRepositoryInterface;
use App\Modules\Catalog\Domain\Repositories\GenericProductRepositoryInterface;

class DeleteGenericProductUseCase
{
    public function __construct(
        private readonly GenericProductRepositoryInterface $repository,
        private readonly CatalogUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Producto genérico no encontrado.');
        }

        $this->usage->forProduct($id)->assertFree('el producto', 'Desactívelo en su lugar.');

        $this->repository->delete($id);
    }
}
