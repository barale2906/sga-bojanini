<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Repositories;

use App\Modules\Catalog\Domain\ValueObjects\ItemUsage;
use App\Modules\Catalog\Domain\ValueObjects\PresentationUsage;
use App\Modules\Catalog\Domain\ValueObjects\ReferenceUsage;

/** Consulta qué sigue usando un registro del catálogo antes de eliminarlo. */
interface CatalogUsageRepositoryInterface
{
    public function forCategory(int $categoryId): ReferenceUsage;

    public function forUnit(int $unitId): ReferenceUsage;

    public function forClassification(int $classificationId): ReferenceUsage;

    public function forProduct(int $productId): ItemUsage;

    public function forVariant(int $variantId): ItemUsage;

    public function forSupplier(int $supplierId): ItemUsage;

    public function forPresentation(int $presentationId): PresentationUsage;
}
