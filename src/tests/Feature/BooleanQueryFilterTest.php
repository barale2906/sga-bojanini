<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\SupplierModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\UnitOfMeasureModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\LocationModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\ZoneModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Los filtros de sí/no llegan como texto en la URL: `true`/`false` deben
 * equivaler a `1`/`0` (las apps instaladas envían `is_active=true`).
 */
class BooleanQueryFilterTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);

        $admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->token = $admin->createToken('test', $admin->getAllPermissions()->pluck('name')->toArray())->plainTextToken;

        $warehouse = WarehouseModel::create(['name' => 'Bodega', 'code' => 'BOD-01', 'is_active' => true]);

        foreach ([true, false] as $active) {
            $suffix = $active ? 'A' : 'I';
            SupplierModel::create(['name' => "Proveedor {$suffix}", 'tax_id' => "900-{$suffix}", 'is_active' => $active]);
            UnitOfMeasureModel::create(['name' => "Unidad {$suffix}", 'abbreviation' => "u{$suffix}", 'is_active' => $active, 'is_base' => $active]);
            $zone = ZoneModel::create(['warehouse_id' => $warehouse->id, 'name' => "Zona {$suffix}", 'code' => "Z-{$suffix}", 'type' => 'ambient', 'is_active' => $active]);
            LocationModel::create(['zone_id' => $zone->id, 'name' => "Estante {$suffix}", 'code' => "E-{$suffix}", 'is_active' => $active]);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function filters(): array
    {
        return [
            'proveedores'       => ['suppliers', 'is_active'],
            'unidades activas'  => ['units-of-measure', 'is_active'],
            'unidades base'     => ['units-of-measure', 'is_base'],
            'zonas'             => ['zones', 'is_active'],
            'ubicaciones'       => ['locations', 'is_active'],
        ];
    }

    /** @return array<int, bool> valores distintos del campo en la respuesta */
    private function valuesFor(string $path, string $field, string $query): array
    {
        $response = $this->withHeaders(['Authorization' => "Bearer {$this->token}"])
            ->getJson("/api/v1/{$path}{$query}")
            ->assertOk();

        return collect($response->json('data'))->pluck($field)->unique()->sort()->values()->all();
    }

    #[DataProvider('filters')]
    public function test_true_y_1_devuelven_solo_los_que_cumplen(string $path, string $field): void
    {
        $this->assertSame([true], $this->valuesFor($path, $field, "?{$field}=true"));
        $this->assertSame([true], $this->valuesFor($path, $field, "?{$field}=1"));
    }

    #[DataProvider('filters')]
    public function test_false_y_0_devuelven_solo_los_que_no_cumplen(string $path, string $field): void
    {
        $this->assertSame([false], $this->valuesFor($path, $field, "?{$field}=false"));
        $this->assertSame([false], $this->valuesFor($path, $field, "?{$field}=0"));
    }

    #[DataProvider('filters')]
    public function test_sin_filtro_o_vacio_devuelve_todos(string $path, string $field): void
    {
        $this->assertSame([false, true], $this->valuesFor($path, $field, ''));
        $this->assertSame([false, true], $this->valuesFor($path, $field, "?{$field}="));
    }
}
