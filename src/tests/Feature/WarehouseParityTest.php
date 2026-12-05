<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\ProductVariantModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\SupplierModel;
use App\Modules\Monitoring\Infrastructure\Persistence\Models\SensorModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\LocationModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\ZoneModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Correcciones detectadas al igualar la app móvil con el web: códigos que se
 * conservan, activar/desactivar almacenes, no eliminar lo que está en uso,
 * asignación al creador y permisos del log.
 */
class WarehouseParityTest extends TestCase
{
    use RefreshDatabase;

    private UserModel $admin;

    private string $token;

    private WarehouseModel $warehouse;

    private ZoneModel $zone;

    private LocationModel $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\SiteSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder']);

        $this->admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->token = $this->tokenFor($this->admin);

        $this->warehouse = WarehouseModel::create(['name' => 'Bodega', 'code' => 'BOD-01', 'is_active' => true]);
        $this->zone = ZoneModel::create([
            'warehouse_id' => $this->warehouse->id, 'name' => 'Zona fría', 'code' => 'ZF-01', 'type' => 'cold', 'is_active' => true,
        ]);
        $this->location = LocationModel::create(['zone_id' => $this->zone->id, 'name' => 'Estante', 'code' => 'EST-01', 'is_active' => true]);
    }

    private function tokenFor(UserModel $user): string
    {
        return $user->createToken('test', $user->getAllPermissions()->pluck('name')->toArray())->plainTextToken;
    }

    private function asAdmin(): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->token}"]);
    }

    private function sensor(bool $active = true): SensorModel
    {
        return SensorModel::create([
            'zone_id' => $this->zone->id, 'code' => 'IOT-NEVERA-01', 'name' => 'Nevera',
            'type' => 'temperature', 'unit' => '°C', 'is_active' => $active,
        ]);
    }

    private function stockInLocation(float $quantity): void
    {
        $variantId = ProductVariantModel::query()->firstOrFail()->id;
        $batchId = DB::table('batches')->insertGetId([
            'product_variant_id' => $variantId, 'lot_number' => 'L-1', 'expiration_date' => now()->addYear(),
            'quantity_received' => 5, 'quantity_available' => $quantity, 'status' => 'active', 'received_at' => now(),
        ]);
        DB::table('batch_location')->insert(['batch_id' => $batchId, 'location_id' => $this->location->id, 'quantity' => $quantity]);
    }

    private function pendingDocument(string $column): void
    {
        $other = WarehouseModel::create(['name' => 'Otra', 'code' => 'OTRA', 'is_active' => true]);
        DB::table('movement_documents')->insert([
            'document_number' => 'DOC-1', 'document_type' => 'transfer', 'warehouse_id' => $other->id,
            'user_id' => $this->admin->id, 'status' => 'pending_signature',
            ...[$column => $this->warehouse->id],
        ]);
    }

    private function purchaseOrder(string $status): void
    {
        $supplier = SupplierModel::create(['name' => 'Proveedor', 'tax_id' => '900', 'is_active' => true, 'supplier_type' => 'both']);
        DB::table('purchase_orders')->insert([
            'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse->id, 'code' => 'OC-1',
            'status' => $status, 'created_by' => $this->admin->id,
        ]);
    }

    // ── Códigos que se conservan ─────────────────────────────────────────────

    public function test_editar_un_sensor_sin_codigo_conserva_el_actual(): void
    {
        $sensor = $this->sensor();
        $payload = ['zone_id' => $this->zone->id, 'name' => 'Nevera farmacia', 'type' => 'temperature', 'unit' => '°C'];

        $this->asAdmin()->putJson("/api/v1/sensors/{$sensor->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.code', 'IOT-NEVERA-01');

        $this->asAdmin()->putJson("/api/v1/sensors/{$sensor->id}", [...$payload, 'code' => 'NUEVO-01'])
            ->assertStatus(200)
            ->assertJsonPath('data.code', 'NUEVO-01');
    }

    public function test_editar_un_almacen_sin_codigos_conserva_los_actuales(): void
    {
        $this->asAdmin()->putJson("/api/v1/warehouses/{$this->warehouse->id}", ['name' => 'Bodega principal'])
            ->assertStatus(200)
            ->assertJsonPath('data.code', 'BOD-01');

        $this->asAdmin()->putJson("/api/v1/warehouses/{$this->warehouse->id}", [
            'name' => 'Bodega renombrada',
            'zones' => [
                [
                    'id' => $this->zone->id, 'name' => 'Zona renombrada', 'type' => 'cold',
                    'locations' => [['id' => $this->location->id, 'name' => 'Estante renombrado'], ['name' => 'Estante nuevo']],
                ],
                ['name' => 'Zona nueva', 'type' => 'ambient'],
            ],
        ])->assertStatus(200);

        $this->assertDatabaseHas('warehouses', ['id' => $this->warehouse->id, 'code' => 'BOD-01']);
        $this->assertDatabaseHas('zones', ['id' => $this->zone->id, 'code' => 'ZF-01', 'name' => 'Zona renombrada']);
        $this->assertDatabaseHas('locations', ['id' => $this->location->id, 'code' => 'EST-01']);
        $this->assertDatabaseHas('zones', ['warehouse_id' => $this->warehouse->id, 'code' => 'ZONA-NUEVA']);
        $this->assertDatabaseHas('locations', ['zone_id' => $this->zone->id, 'code' => 'ESTANTE-NUEVO']);
    }

    // ── Activar y desactivar ─────────────────────────────────────────────────

    public function test_se_puede_desactivar_y_reactivar_un_almacen(): void
    {
        $url = "/api/v1/warehouses/{$this->warehouse->id}";

        $this->asAdmin()->putJson($url, ['name' => 'Bodega', 'is_active' => false])
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // Sin el campo se conserva lo que había.
        $this->asAdmin()->putJson($url, ['name' => 'Bodega'])->assertJsonPath('data.is_active', false);

        $this->asAdmin()->putJson($url, [
            'name' => 'Bodega', 'is_active' => true,
            'zones' => [['id' => $this->zone->id, 'name' => 'Zona fría', 'type' => 'cold']],
        ])->assertStatus(200)->assertJsonPath('data.is_active', true);
    }

    // ── No eliminar lo que está en uso ───────────────────────────────────────

    public function test_no_se_elimina_con_existencias(): void
    {
        $this->stockInLocation(5);

        foreach (["locations/{$this->location->id}", "zones/{$this->zone->id}", "warehouses/{$this->warehouse->id}"] as $path) {
            $response = $this->asAdmin()->deleteJson("/api/v1/{$path}")->assertStatus(409);
            $this->assertStringContainsString('existencias', $response->json('message'));
        }

        $this->assertNotSoftDeleted('locations', ['id' => $this->location->id]);
    }

    public function test_no_se_elimina_un_almacen_con_saldo_sin_ubicacion(): void
    {
        DB::table('stock_summaries')->insert([
            'warehouse_id' => $this->warehouse->id,
            'product_variant_id' => ProductVariantModel::query()->firstOrFail()->id,
            'total_quantity' => 3, 'reserved_quantity' => 0, 'available_quantity' => 3,
        ]);

        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(409);
    }

    public function test_con_saldo_en_cero_si_se_elimina(): void
    {
        $this->stockInLocation(0);

        $this->asAdmin()->deleteJson("/api/v1/locations/{$this->location->id}")->assertStatus(200);
        $this->asAdmin()->deleteJson("/api/v1/zones/{$this->zone->id}")->assertStatus(200);
        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(200);
    }

    public function test_no_se_elimina_con_equipos_activos_ni_desactivados(): void
    {
        $sensor = $this->sensor();

        $this->asAdmin()->deleteJson("/api/v1/zones/{$this->zone->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la zona porque tiene 1 equipo de monitoreo activo.');
        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(409);

        $sensor->update(['is_active' => false]);

        $this->asAdmin()->deleteJson("/api/v1/zones/{$this->zone->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la zona porque tiene 1 equipo de monitoreo registrado.');
    }

    public function test_no_se_elimina_un_almacen_con_comprobantes_pendientes_de_origen(): void
    {
        $this->pendingDocument('warehouse_id');

        $response = $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(409);
        $this->assertStringContainsString('1 comprobante pendiente de firma', $response->json('message'));
    }

    public function test_no_se_elimina_un_almacen_con_comprobantes_pendientes_de_destino(): void
    {
        $this->pendingDocument('warehouse_to_id');

        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(409);
    }

    public function test_un_borrador_de_compra_impide_eliminar_y_se_listan_todos_los_motivos(): void
    {
        $this->purchaseOrder('draft');
        $this->sensor();
        $this->stockInLocation(2);

        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el almacén porque tiene existencias, 1 equipo de monitoreo activo y 1 orden de compra o gasto sin terminar.');
    }

    public function test_las_ordenes_terminadas_tambien_impiden_eliminar(): void
    {
        $this->purchaseOrder('cancelled');

        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el almacén porque tiene 1 orden de compra o gasto registrada. Desactívelo en su lugar.');
    }

    public function test_el_historial_de_movimientos_impide_eliminar_almacen_zona_y_ubicacion(): void
    {
        $documentId = DB::table('movement_documents')->insertGetId([
            'document_number' => 'DOC-HIS', 'document_type' => 'exit', 'warehouse_id' => $this->warehouse->id,
            'user_id' => $this->admin->id, 'status' => 'confirmed',
        ]);
        DB::table('stock_movements')->insert([
            'movement_document_id' => $documentId, 'warehouse_id' => $this->warehouse->id, 'location_from_id' => $this->location->id,
            'product_variant_id' => ProductVariantModel::query()->firstOrFail()->id,
            'movement_type' => 'exit', 'quantity' => -1, 'user_id' => $this->admin->id, 'status' => 'confirmed',
        ]);

        $this->asAdmin()->deleteJson("/api/v1/locations/{$this->location->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la ubicación porque tiene historial de movimientos.');
        $this->asAdmin()->deleteJson("/api/v1/zones/{$this->zone->id}")->assertStatus(409);
        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el almacén porque tiene historial de movimientos. Desactívelo en su lugar.');
    }

    public function test_un_almacen_sin_registros_se_elimina_con_su_estructura(): void
    {
        $this->asAdmin()->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertStatus(200);
    }

    // ── Asignación al creador ────────────────────────────────────────────────

    public function test_quien_crea_un_almacen_queda_asignado_a_el(): void
    {
        $manager = UserModel::create([
            'name' => 'Jefe', 'email' => 'jefe.creador@sga.bojanini.com', 'password' => bcrypt('Test1234!'), 'is_active' => true,
        ]);
        $manager->assignRole('jefe_almacen');
        $headers = ['Authorization' => "Bearer {$this->tokenFor($manager)}"];

        $simple = $this->withHeaders($headers)->postJson('/api/v1/warehouses', ['name' => 'Anexo'])
            ->assertStatus(201)->json('data.id');
        $structured = $this->withHeaders($headers)->postJson('/api/v1/warehouses', [
            'name' => 'Anexo dos', 'zones' => [['name' => 'Zona', 'type' => 'ambient']],
        ])->assertStatus(201)->json('data.id');

        foreach ([$simple, $structured] as $id) {
            $this->assertDatabaseHas('user_warehouse', ['user_id' => $manager->id, 'warehouse_id' => $id]);
            $this->assertDatabaseHas('user_warehouse', ['user_id' => $this->admin->id, 'warehouse_id' => $id]);
            $this->withHeaders($headers)->getJson("/api/v1/warehouses/{$id}")->assertStatus(200);
        }
    }

    // ── Log ──────────────────────────────────────────────────────────────────

    public function test_el_permiso_del_log_se_lee_en_octal_del_entorno(): void
    {
        $this->assertSame(
            octdec((string) env('LOG_FILE_PERMISSION', '0644')),
            config('logging.channels.daily.permission'),
        );
    }
}
