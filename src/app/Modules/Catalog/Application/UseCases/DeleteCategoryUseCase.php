<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\UseCases;

use App\Modules\Catalog\Domain\Repositories\CatalogUsageRepositoryInterface;
use App\Modules\Catalog\Domain\Repositories\CategoryRepositoryInterface;

class DeleteCategoryUseCase
{
    public function __construct(
        private readonly CategoryRepositoryInterface $repository,
        private readonly CatalogUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Categoría no encontrada.');
        }

        $this->usage->forCategory($id)->assertFree('la categoría');

        $this->repository->delete($id);
    }
}
