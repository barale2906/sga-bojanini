<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Correcciones del catálogo: no eliminar lo que está en uso (con el motivo) y
 * permitir activar y desactivar registros al editarlos.
 */
class CatalogParityTest extends TestCase
{
    use RefreshDatabase;

    private UserModel $admin;

    private string $token;

    private int $categoryId;

    private int $unitId;

    private int $classificationId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);

        $this->admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->token = $this->admin->createToken('test', $this->admin->getAllPermissions()->pluck('name')->toArray())->plainTextToken;

        $this->categoryId = $this->insert('categories', ['name' => 'Insumos', 'code' => 'INS']);
        $this->unitId = $this->insert('units_of_measure', ['name' => 'Unidad', 'abbreviation' => 'und']);
        $this->classificationId = $this->insert('product_classifications', ['name' => 'Dispositivo', 'code' => 'DIS']);
    }

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId([...$values, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(array $values = []): int
    {
        static $sequence = 0;
        $sequence++;

        return $this->insert('product_generics', [
            'name' => "Producto {$sequence}", 'barcode' => sprintf('%06d', 900000 + $sequence),
            'category_id' => $this->categoryId, 'base_unit_id' => $this->unitId, ...$values,
        ]);
    }

    private function variant(int $productId): int
    {
        return $this->insert('product_variants', ['generic_product_id' => $productId, 'lab_brand' => 'Marca']);
    }

    private function supplier(): int
    {
        return $this->insert('suppliers', ['name' => 'Proveedor', 'supplier_type' => 'both']);
    }

    private function warehouseId(): int
    {
        return DB::table('warehouses')->where('code', 'W-CAT')->value('id')
            ?? $this->insert('warehouses', ['name' => 'Bodega', 'code' => 'W-CAT']);
    }

    private function stock(int $variantId, float $quantity): void
    {
        DB::table('batches')->insert([
            'product_variant_id' => $variantId, 'lot_number' => "L-{$variantId}", 'expiration_date' => now()->addYear(),
            'quantity_received' => 5, 'quantity_available' => $quantity, 'status' => 'active', 'received_at' => now(),
        ]);
    }

    private function orderItem(int $variantId, string $status, ?int $supplierId = null, ?int $presentationId = null): void
    {
        static $sequence = 0;
        $sequence++;
        $orderId = $this->insert('purchase_orders', [
            'supplier_id' => $supplierId ?? $this->supplier(), 'warehouse_id' => $this->warehouseId(),
            'code' => "OC-CAT-{$sequence}", 'status' => $status, 'created_by' => $this->admin->id,
        ]);
        $presentationId ??= $this->insert('product_presentations', [
            'name' => 'Caja', 'code' => "CJ-{$sequence}", 'units_of_measure_id' => $this->unitId, 'factor_to_base' => 1, 'level' => 1,
        ]);
        DB::table('purchase_order_items')->insert([
            'purchase_order_id' => $orderId, 'product_variant_id' => $variantId, 'product_presentation_id' => $presentationId,
            'quantity_requested' => 1, 'quantity_requested_base' => 1, 'unit_price' => 1, 'total_price' => 1,
        ]);
    }

    private function remove(string $path): TestResponse
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->token}"])->deleteJson("/api/v1/{$path}");
    }

    private function update(string $path, array $payload): TestResponse
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->token}"])->putJson("/api/v1/{$path}", $payload);
    }

    // ── Categorías y unidades (B-7) ──────────────────────────────────────────

    public function test_no_se_elimina_una_categoria_ni_una_unidad_en_uso(): void
    {
        $this->product();
        $this->product();

        $this->remove("categories/{$this->categoryId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la categoría porque está en uso por 2 productos.');
        $this->remove("units-of-measure/{$this->unitId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la unidad de medida porque está en uso por 2 productos.');
    }

    public function test_un_producto_eliminado_sigue_impidiendo_eliminar_y_se_explica(): void
    {
        $this->product(['deleted_at' => now()]);

        $this->remove("categories/{$this->categoryId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la categoría porque está en uso por productos ya eliminados que se conservan en el historial.');
    }

    public function test_una_presentacion_impide_eliminar_su_unidad(): void
    {
        $this->insert('product_presentations', [
            'name' => 'Caja', 'code' => 'CJ', 'units_of_measure_id' => $this->unitId, 'factor_to_base' => 10, 'level' => 1,
        ]);

        $this->remove("units-of-measure/{$this->unitId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la unidad de medida porque está en uso por 1 presentación.');
    }

    public function test_sin_uso_se_eliminan(): void
    {
        $this->remove("categories/{$this->categoryId}")->assertStatus(200);
        $this->remove("units-of-measure/{$this->unitId}")->assertStatus(200);
        $this->remove("product-classifications/{$this->classificationId}")->assertStatus(200);
    }

    // ── Clasificaciones (B-8) ────────────────────────────────────────────────

    public function test_no_se_elimina_una_clasificacion_en_uso(): void
    {
        $productId = $this->product(['classification_id' => $this->classificationId]);

        $this->remove("product-classifications/{$this->classificationId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la clasificación porque está en uso por 1 producto.');
        $this->assertDatabaseHas('product_generics', ['id' => $productId, 'classification_id' => $this->classificationId]);
    }

    public function test_un_producto_eliminado_no_impide_eliminar_la_clasificacion(): void
    {
        $this->product(['classification_id' => $this->classificationId, 'deleted_at' => now()]);

        $this->remove("product-classifications/{$this->classificationId}")->assertStatus(200);
    }

    // ── Activar y desactivar (B-9) ───────────────────────────────────────────

    public function test_se_puede_desactivar_y_reactivar_al_editar(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        $supplierId = $this->supplier();
        $cases = [
            ['categories', "categories/{$this->categoryId}", ['name' => 'Insumos', 'code' => 'INS']],
            ['units_of_measure', "units-of-measure/{$this->unitId}", ['name' => 'Unidad', 'abbreviation' => 'und']],
            ['product_generics', "generic-products/{$productId}", ['name' => 'P', 'category_id' => $this->categoryId, 'base_unit_id' => $this->unitId]],
            ['product_variants', "generic-products/{$productId}/variants/{$variantId}", ['lab_brand' => 'Marca']],
            ['suppliers', "suppliers/{$supplierId}", ['name' => 'Proveedor']],
        ];

        foreach ($cases as [$table, $path, $payload]) {
            $id = (int) basename($path);

            $this->update($path, [...$payload, 'is_active' => false])->assertStatus(200)->assertJsonPath('data.is_active', false);
            $this->assertDatabaseHas($table, ['id' => $id, 'is_active' => false]);

            // Sin el campo se conserva lo que había.
            $this->update($path, $payload)->assertStatus(200)->assertJsonPath('data.is_active', false);

            $this->update($path, [...$payload, 'is_active' => true])->assertStatus(200)->assertJsonPath('data.is_active', true);
        }
    }

    // ── Edición de unidades (B-11) ───────────────────────────────────────────

    public function test_se_edita_una_unidad_conservando_su_abreviatura(): void
    {
        $this->update("units-of-measure/{$this->unitId}", ['name' => 'Unidad suelta', 'abbreviation' => 'und'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Unidad suelta');
    }

    public function test_no_se_puede_tomar_la_abreviatura_de_otra_unidad(): void
    {
        $this->insert('units_of_measure', ['name' => 'Caja', 'abbreviation' => 'cj']);

        $this->update("units-of-measure/{$this->unitId}", ['name' => 'Unidad', 'abbreviation' => 'cj'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('abbreviation');
    }

    // ── Productos, variantes y proveedores (B-10) ────────────────────────────

    public function test_no_se_elimina_un_producto_ni_una_variante_con_existencias(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        $this->stock($variantId, 5);

        $this->remove("generic-products/{$productId}/variants/{$variantId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la variante porque tiene existencias.');
        $this->remove("generic-products/{$productId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el producto porque tiene existencias.');
    }

    public function test_un_saldo_de_resumen_tambien_cuenta_como_existencias(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        DB::table('stock_summaries')->insert([
            'warehouse_id' => $this->warehouseId(), 'product_variant_id' => $variantId,
            'total_quantity' => 2, 'reserved_quantity' => 0, 'available_quantity' => 2,
        ]);

        $this->remove("generic-products/{$productId}")->assertStatus(409);
    }

    public function test_con_historial_no_se_eliminan_aunque_no_queden_existencias_ni_ordenes_abiertas(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        $this->stock($variantId, 0);
        $this->orderItem($variantId, 'received');

        $this->remove("generic-products/{$productId}/variants/{$variantId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la variante porque tiene historial de movimientos o compras. Desactívela en su lugar.');
        $this->remove("generic-products/{$productId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el producto porque tiene historial de movimientos o compras y 1 variante. Desactívelo en su lugar.');
    }

    public function test_sin_registros_se_eliminan_la_variante_el_producto_y_el_proveedor(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);

        $this->remove("generic-products/{$productId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el producto porque tiene 1 variante. Desactívelo en su lugar.');
        $this->remove("generic-products/{$productId}/variants/{$variantId}")->assertStatus(200);
        $this->remove("generic-products/{$productId}")->assertStatus(200);
        $this->remove("suppliers/{$this->supplier()}")->assertStatus(200);
    }

    public function test_los_vinculos_entre_proveedor_y_variante_impiden_eliminar_ambos(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        $supplierId = $this->supplier();
        DB::table('product_variant_supplier')->insert(['product_variant_id' => $variantId, 'supplier_id' => $supplierId]);

        $this->remove("generic-products/{$productId}/variants/{$variantId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la variante porque tiene 1 proveedor asociado. Desactívela en su lugar.');
        $this->remove("suppliers/{$supplierId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el proveedor porque tiene 1 variante asociada. Desactívelo en su lugar.');
    }

    public function test_no_se_elimina_una_categoria_con_subcategorias(): void
    {
        $parentId = $this->insert('categories', ['name' => 'Protección', 'code' => 'PRO']);
        $this->insert('categories', ['name' => 'Guantes', 'code' => 'GUA', 'parent_id' => $parentId]);

        $this->remove("categories/{$parentId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la categoría porque está en uso por 1 subcategoría.');
    }

    public function test_un_componente_de_kit_no_se_elimina_mientras_el_kit_exista(): void
    {
        $componentId = $this->product();
        $kitId = $this->product(['product_type' => 'kit']);
        $this->insert('product_kit_components', [
            'kit_generic_id' => $kitId, 'component_generic_id' => $componentId, 'quantity_per_kit' => 2,
        ]);

        $this->remove("generic-products/{$componentId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el producto porque tiene 1 kit que lo incluye.');

        $this->remove("generic-products/{$kitId}")->assertStatus(200);
        $this->remove("generic-products/{$componentId}")->assertStatus(200);
    }

    public function test_las_ordenes_sin_terminar_impiden_eliminar_producto_variante_y_proveedor(): void
    {
        $productId = $this->product();
        $variantId = $this->variant($productId);
        $supplierId = $this->supplier();
        $this->orderItem($variantId, 'draft', $supplierId);

        $expected = 'porque tiene 1 orden de compra o gasto sin terminar.';
        $this->remove("generic-products/{$productId}")->assertStatus(409)->assertJsonPath('message', "No se puede eliminar el producto {$expected}");
        $this->remove("generic-products/{$productId}/variants/{$variantId}")->assertStatus(409)->assertJsonPath('message', "No se puede eliminar la variante {$expected}");
        $this->remove("suppliers/{$supplierId}")->assertStatus(409)->assertJsonPath('message', "No se puede eliminar el proveedor {$expected}");
    }

    public function test_un_proveedor_con_ordenes_terminadas_tampoco_se_elimina(): void
    {
        $supplierId = $this->supplier();
        $this->orderItem($this->variant($this->product()), 'cancelled', $supplierId);

        $this->remove("suppliers/{$supplierId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el proveedor porque tiene compras, activos o mantenimientos registrados. Desactívelo en su lugar.');
    }

    // ── Presentaciones (B-12 a B-15) ─────────────────────────────────────────

    private function presentation(array $values = []): int
    {
        static $sequence = 0;
        $sequence++;

        return $this->insert('product_presentations', [
            'name' => "Presentación {$sequence}", 'code' => "PR-{$sequence}",
            'units_of_measure_id' => $this->unitId, 'factor_to_base' => 100, 'level' => 1, ...$values,
        ]);
    }

    private function child(int $parentId): int
    {
        return $this->presentation(['parent_id' => $parentId, 'level' => 2, 'quantity_per_parent' => 10, 'factor_to_base' => 10]);
    }

    private function assign(int $productId, int $presentationId, bool $default = false): void
    {
        $this->insert('product_presentation', [
            'generic_product_id' => $productId, 'presentation_id' => $presentationId, 'is_purchase_default' => $default,
        ]);
    }

    public function test_no_se_elimina_una_presentacion_de_la_que_dependen_otras_o_asignada(): void
    {
        $parent = $this->presentation();
        $this->child($parent);
        $this->assign($this->product(), $parent);

        $this->remove("presentations/{$parent}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la presentación porque está en uso por 1 presentación que depende de ella y 1 producto.');
        $this->assertDatabaseHas('product_presentations', ['id' => $parent]);
    }

    public function test_no_se_elimina_una_presentacion_usada_en_ordenes_o_por_un_proveedor(): void
    {
        $presentation = $this->presentation();
        $variant = $this->variant($this->product());
        $this->orderItem($variant, 'received', presentationId: $presentation);
        $this->insert('product_variant_supplier', [
            'product_variant_id' => $variant, 'supplier_id' => $this->supplier(), 'product_presentation_id' => $presentation,
        ]);

        $this->remove("presentations/{$presentation}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la presentación porque está en uso por órdenes de compra o gasto registradas y 1 relación con un proveedor.');
    }

    public function test_se_elimina_una_presentacion_libre(): void
    {
        $presentation = $this->presentation();

        $this->remove("presentations/{$presentation}")->assertSuccessful();
        $this->assertDatabaseMissing('product_presentations', ['id' => $presentation]);
    }

    public function test_una_presentacion_puede_volver_a_ser_de_primer_nivel(): void
    {
        $child = $this->child($this->presentation());

        $this->update("presentations/{$child}", ['parent_id' => null, 'quantity_per_parent' => null, 'level' => 1, 'factor_to_base' => 10])
            ->assertStatus(200)
            ->assertJsonPath('data.parent_id', null)
            ->assertJsonPath('data.quantity_per_parent', null);
    }

    public function test_sin_el_campo_se_conserva_la_presentacion_superior(): void
    {
        $parent = $this->presentation();
        $child = $this->child($parent);

        $this->update("presentations/{$child}", ['name' => 'Blíster'])
            ->assertStatus(200)
            ->assertJsonPath('data.parent_id', $parent)
            ->assertJsonPath('data.quantity_per_parent', 10);
    }

    public function test_no_se_cambia_el_factor_de_una_presentacion_de_la_que_dependen_otras(): void
    {
        $parent = $this->presentation();
        $this->child($parent);

        $this->update("presentations/{$parent}", ['factor_to_base' => 50])
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede cambiar el factor ni el nivel de una presentación de la que dependen otras.');
        $this->update("presentations/{$parent}", ['name' => 'Caja grande', 'factor_to_base' => 100, 'level' => 1])
            ->assertStatus(200);
    }

    public function test_las_presentaciones_del_producto_dicen_cual_es_la_de_compra(): void
    {
        $product = $this->product();
        $first = $this->presentation();
        $second = $this->presentation();
        $this->assign($product, $first);
        $this->assign($product, $second, true);

        $data = $this->withToken($this->token)->getJson("/api/v1/generic-products/{$product}/presentations")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(
            [$first => false, $second => true],
            collect($data)->mapWithKeys(fn ($p) => [$p['id'] => $p['is_purchase_default']])->sortKeys()->all(),
        );
    }

    // ── Relación proveedor ↔ variante (B-16) ─────────────────────────────────

    public function test_se_puede_borrar_la_referencia_y_la_presentacion_de_un_proveedor(): void
    {
        $supplier = $this->supplier();
        $variant = $this->variant($this->product());
        $presentation = $this->presentation();
        $this->insert('product_variant_supplier', [
            'product_variant_id' => $variant, 'supplier_id' => $supplier, 'supplier_sku' => 'REF-1',
            'product_presentation_id' => $presentation, 'unit_price' => 500,
        ]);

        $this->update("suppliers/{$supplier}/variants/{$variant}", ['supplier_sku' => null, 'product_presentation_id' => null, 'unit_price' => null])
            ->assertStatus(200)
            ->assertJsonPath('data.pivot.supplier_sku', null)
            ->assertJsonPath('data.pivot.product_presentation_id', null)
            // Los datos que no admiten vacío se conservan.
            ->assertJsonPath('data.pivot.unit_price', 500);
    }
}
