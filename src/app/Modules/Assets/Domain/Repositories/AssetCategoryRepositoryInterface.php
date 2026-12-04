<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain\Repositories;

use App\Modules\Assets\Domain\Entities\AssetCategory;

interface AssetCategoryRepositoryInterface
{
    public function findById(int $id): ?AssetCategory;

    public function findByCode(string $code): ?AssetCategory;

    /** Id de una categoría eliminada que aún ocupa el código. */
    public function findDeletedIdByCode(string $code): ?int;

    /** @return AssetCategory[] */
    public function findAll(array $filters = []): array;

    public function save(AssetCategory $category): AssetCategory;

    public function delete(int $id): void;

    public function hasAssets(int $id): bool;
}
