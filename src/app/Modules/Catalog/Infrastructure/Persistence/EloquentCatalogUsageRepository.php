<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Catalog\Domain\Repositories\CatalogUsageRepositoryInterface;
use App\Modules\Catalog\Domain\ValueObjects\ItemUsage;
use App\Modules\Catalog\Domain\ValueObjects\PresentationUsage;
use App\Modules\Catalog\Domain\ValueObjects\ReferenceUsage;
use App\Modules\Purchasing\Domain\Enums\PurchaseOrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EloquentCatalogUsageRepository implements CatalogUsageRepositoryInterface
{
    public function forCategory(int $categoryId): ReferenceUsage
    {
        return $this->referencedByProducts('category_id', $categoryId);
    }

    public function forUnit(int $unitId): ReferenceUsage
    {
        return $this->referencedByProducts(
            'base_unit_id',
            $unitId,
            DB::table('product_presentations')->where('units_of_measure_id', $unitId)->count(),
        );
    }

    public function forClassification(int $classificationId): ReferenceUsage
    {
        // Un producto eliminado no impide borrarla: la llave foránea la deja en nulo.
        return new ReferenceUsage(
            products: DB::table('product_generics')
                ->where('classification_id', $classificationId)
                ->whereNull('deleted_at')
                ->count(),
        );
    }

    public function forProduct(int $productId): ItemUsage
    {
        $variantIds = DB::table('product_variants')->where('generic_product_id', $productId)->pluck('id')->all();

        return new ItemUsage(
            hasStock: $this->hasStock($variantIds),
            kits: DB::table('product_kit_components as k')
                ->join('product_generics as kit', 'k.kit_generic_id', '=', 'kit.id')
                ->where('k.component_generic_id', $productId)
                ->whereNull('kit.deleted_at')
                ->count(),
            openPurchaseOrders: $this->openOrdersWith($variantIds),
        );
    }

    public function forVariant(int $variantId): ItemUsage
    {
        return new ItemUsage(
            hasStock: $this->hasStock([$variantId]),
            openPurchaseOrders: $this->openOrdersWith([$variantId]),
        );
    }

    public function forSupplier(int $supplierId): ItemUsage
    {
        return new ItemUsage(openPurchaseOrders: $this->openOrders()->where('supplier_id', $supplierId)->count());
    }

    public function forPresentation(int $presentationId): PresentationUsage
    {
        return new PresentationUsage(
            children: DB::table('product_presentations')->where('parent_id', $presentationId)->count(),
            products: DB::table('product_presentation as pp')
                ->join('product_generics as g', 'pp.generic_product_id', '=', 'g.id')
                ->where('pp.presentation_id', $presentationId)
                ->whereNull('g.deleted_at')
                ->count(),
            // La llave foránea cuenta las líneas de cualquier orden.
            inOrders: DB::table('purchase_order_items')->where('product_presentation_id', $presentationId)->exists()
                || DB::table('consolidated_purchase_order_items')->where('product_presentation_id', $presentationId)->exists(),
            supplierRelations: DB::table('product_variant_supplier')->where('product_presentation_id', $presentationId)->count(),
        );
    }

    /** La llave foránea también cuenta los productos eliminados lógicamente. */
    private function referencedByProducts(string $column, int $id, int $presentations = 0): ReferenceUsage
    {
        $products = fn (): Builder => DB::table('product_generics')->where($column, $id);

        return new ReferenceUsage(
            products: $products()->whereNull('deleted_at')->count(),
            deletedProducts: $products()->whereNotNull('deleted_at')->count(),
            presentations: $presentations,
        );
    }

    /** @param array<int, int> $variantIds */
    private function hasStock(array $variantIds): bool
    {
        return DB::table('batches')->whereIn('product_variant_id', $variantIds)->where('quantity_available', '>', 0)->exists()
            || DB::table('stock_summaries')->whereIn('product_variant_id', $variantIds)->where('total_quantity', '>', 0)->exists();
    }

    /** @param array<int, int> $variantIds */
    private function openOrdersWith(array $variantIds): int
    {
        return $this->openOrders()
            ->whereExists(fn (Builder $query) => $query
                ->from('purchase_order_items')
                ->whereColumn('purchase_order_items.purchase_order_id', 'purchase_orders.id')
                ->whereIn('purchase_order_items.product_variant_id', $variantIds))
            ->count();
    }

    private function openOrders(): Builder
    {
        return DB::table('purchase_orders')->whereIn('status', PurchaseOrderStatus::unfinishedValues());
    }
}
