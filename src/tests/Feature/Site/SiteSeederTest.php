<?php

namespace Tests\Feature\Site;

use App\Modules\Assets\Infrastructure\Persistence\Models\AssetModel;
use App\Modules\Assets\Infrastructure\Persistence\Models\AssetPlaceModel;
use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Database\Seeders\SiteSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Assets\AssetTestCase;

/** El seeder deja en la clínica lo registrado antes de que existiera la relación. */
class SiteSeederTest extends AssetTestCase
{
    public function test_crea_la_sede_de_la_clinica_y_le_asigna_lo_registrado(): void
    {
        $legacy = $this->legacyAsset('Edificio viejo', 'Consultorio 1');
        $gone   = WarehouseModel::create(['name' => 'Antiguo', 'code' => 'ANT-0']);
        $gone->delete();
        WarehouseModel::create(['name' => 'Bodega', 'code' => 'BOD']);

        $this->runSeeder();

        $clinic = SiteModel::where('address', SiteSeeder::CLINIC_ADDRESS)->sole();
        $this->assertSame(SiteSeeder::CLINIC_NAME, $clinic->name);
        $this->assertSame(2, WarehouseModel::withTrashed()->where('site_id', $clinic->id)->count());
        $this->assertSame($clinic->id, $legacy->fresh()->site_id);
        $this->assertSame($clinic->id, $legacy->fresh()->currentPlace->site_id);
    }

    public function test_reutiliza_la_sede_registrada_como_clinica_y_no_choca_con_sus_sitios(): void
    {
        $first  = $this->legacyAsset('Clínica', 'Consultorio 1');
        $second = $this->legacyAsset('Piso 2', 'Consultorio 1');

        $this->runSeeder();

        $clinic = SiteModel::where('address', SiteSeeder::CLINIC_ADDRESS)->sole();
        $this->assertSame('Clínica', $clinic->name);
        $this->assertSame($clinic->id, $first->fresh()->site_id);
        $this->assertSame($clinic->id, $second->fresh()->site_id);
        $this->assertSame('Consultorio 1 (Piso 2)', $second->fresh()->currentPlace->name);
    }

    public function test_repetirlo_no_mueve_lo_organizado_despues(): void
    {
        $this->runSeeder();

        $annex     = SiteModel::create(['name' => 'Anexo', 'is_active' => true]);
        $warehouse = WarehouseModel::create(['name' => 'Del anexo', 'code' => 'ANX', 'site_id' => $annex->id]);
        $asset     = $this->createAsset('BIO', ['place_id' => $this->place('Anexo', 'Sala')->id]);

        $this->runSeeder();

        $this->assertSame($annex->id, $warehouse->fresh()->site_id);
        $this->assertDatabaseHas('assets', ['id' => $asset['id'], 'site_id' => $annex->id]);
        $this->assertSame(1, SiteModel::where('address', SiteSeeder::CLINIC_ADDRESS)->count());
    }

    public function test_entrega_los_permisos_nuevos_segun_lo_que_ya_hacia_cada_rol(): void
    {
        // Una instalación anterior: existen los roles, pero no los permisos de sedes.
        Permission::whereIn('name', SiteSeeder::PERMISSIONS)->get()->each->delete();
        $role = Role::create(['name' => 'bodega', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role->givePermissionTo(['almacenes.ver', 'almacenes.crear']);

        $this->runSeeder();

        $this->assertTrue($role->fresh()->hasPermissionTo('sedes.ver'));
        $this->assertTrue($role->fresh()->hasPermissionTo('sedes.crear'));
        $this->assertFalse($role->fresh()->hasPermissionTo('sedes.eliminar'));

        // Lo que se quite después no vuelve a asignarse.
        $role->revokePermissionTo('sedes.crear');
        $this->runSeeder();

        $this->assertFalse($role->fresh()->hasPermissionTo('sedes.crear'));
    }

    private function runSeeder(): void
    {
        $this->artisan('db:seed', ['--class' => SiteSeeder::class])->assertSuccessful();
    }

    /** Activo tal como quedó antes de la migración: sin sede propia. */
    private function legacyAsset(string $site, string $place): AssetModel
    {
        $placeModel = $this->place($site, $place);
        $asset      = $this->createAsset('BIO', ['place_id' => $placeModel->id]);

        AssetModel::whereKey($asset['id'])->update(['site_id' => null]);
        $this->discardUnusedDefaultSite();

        return AssetModel::findOrFail($asset['id']);
    }

    /** `createAsset` siembra de paso la sede por omisión; sin activos, estorba. */
    private function discardUnusedDefaultSite(): void
    {
        $default = SiteModel::where('name', 'Clínica')->withCount('assets')->first();

        if ($default !== null && $default->assets_count === 0 && ! AssetModel::whereIn('current_place_id', $default->places()->pluck('id'))->exists()) {
            $default->places()->forceDelete();
            $default->forceDelete();
        }
    }
}
