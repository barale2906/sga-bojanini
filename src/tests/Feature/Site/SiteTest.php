<?php

namespace Tests\Feature\Site;

use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Tests\Feature\Assets\AssetTestCase;

/** CRUD de sedes y su relación 1 → N con almacenes y activos. */
class SiteTest extends AssetTestCase
{
    public function test_crud_de_sedes(): void
    {
        $id = $this->withHeaders($this->auth())
            ->postJson('/api/v1/sites', ['name' => ' Clínica Norte ', 'address' => 'Calle 100'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Clínica Norte')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.warehouses_count', 0)
            ->json('data.id');

        $this->withHeaders($this->auth())->getJson('/api/v1/sites?search=Calle+100')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withHeaders($this->auth())
            ->putJson("/api/v1/sites/{$id}", ['name' => 'Clínica Norte', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);

        // Sin `is_active` se conserva el estado.
        $this->withHeaders($this->auth())
            ->putJson("/api/v1/sites/{$id}", ['name' => 'Sede Norte'])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->withHeaders($this->auth())->getJson('/api/v1/sites?is_active=1')->assertJsonCount(0, 'data');
        $this->withHeaders($this->auth())->getJson("/api/v1/sites/{$id}")->assertOk();
        $this->withHeaders($this->auth())->deleteJson("/api/v1/sites/{$id}")->assertOk();
        $this->withHeaders($this->auth())->getJson("/api/v1/sites/{$id}")->assertNotFound();
    }

    public function test_valida_nombre_obligatorio_y_duplicado(): void
    {
        $this->site('Principal');

        $this->withHeaders($this->auth())->postJson('/api/v1/sites', [])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->withHeaders($this->auth())->postJson('/api/v1/sites', ['name' => 'Principal'])
            ->assertStatus(409);
    }

    public function test_no_elimina_una_sede_con_almacenes_activos_o_sitios(): void
    {
        $withWarehouse = $this->site('Con almacén');
        WarehouseModel::create(['name' => 'Bodega', 'code' => 'BOD', 'site_id' => $withWarehouse->id]);
        $asset = $this->createAsset();

        $this->withHeaders($this->auth())->deleteJson("/api/v1/sites/{$withWarehouse->id}")
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, '1 almacén'));
        $this->withHeaders($this->auth())->deleteJson("/api/v1/sites/{$asset['site_id']}")
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, '1 activo'));

        $this->withHeaders($this->auth())->getJson("/api/v1/sites/{$asset['site_id']}")
            ->assertJsonPath('data.assets_count', 1)
            ->assertJsonPath('data.places_count', 1);
    }

    public function test_permisos(): void
    {
        $viewer = $this->userWith(['almacenes.ver']);

        $this->withHeaders($this->auth($viewer))->getJson('/api/v1/sites')->assertOk();
        $this->withHeaders($this->auth($viewer))->postJson('/api/v1/sites', ['name' => 'X'])->assertForbidden();

        $outsider = $this->userWith(['tablero.ver'], 'otro@test.local');
        $this->withHeaders($this->auth($outsider))->getJson('/api/v1/sites')->assertForbidden();
    }

    // ── Almacenes ─────────────────────────────────────────────────────────

    public function test_el_almacen_toma_la_unica_sede_activa_si_no_se_indica(): void
    {
        $site = $this->site('Única');

        $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', ['name' => 'Bodega'])
            ->assertCreated()
            ->assertJsonPath('data.site_id', $site->id)
            ->assertJsonPath('data.site.name', 'Única');
    }

    public function test_exige_la_sede_cuando_no_hay_o_hay_varias(): void
    {
        $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', ['name' => 'Sin sede'])
            ->assertStatus(422)->assertJsonValidationErrors('site_id');

        $this->site('Una');
        $this->site('Dos');

        $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', ['name' => 'Ambiguo'])
            ->assertStatus(422)->assertJsonValidationErrors('site_id');
        $this->assertDatabaseCount('warehouses', 0);
    }

    public function test_rechaza_una_sede_inexistente_o_inactiva_pero_conserva_la_actual(): void
    {
        $open   = $this->site('Abierta');
        $closed = $this->site('Cerrada', active: false);

        foreach ([$closed->id, 999] as $siteId) {
            $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', ['name' => 'Bodega', 'site_id' => $siteId])
                ->assertStatus(422)->assertJsonValidationErrors('site_id');
        }

        $id = $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', ['name' => 'Bodega', 'site_id' => $open->id])
            ->assertCreated()->json('data.id');
        $open->update(['is_active' => false]);

        $this->withHeaders($this->auth())->putJson("/api/v1/warehouses/{$id}", ['name' => 'Bodega 1', 'site_id' => $open->id])
            ->assertOk()->assertJsonPath('data.site_id', $open->id);
    }

    public function test_cambia_conserva_y_filtra_por_sede(): void
    {
        $first  = $this->site('Primera');
        $second = $this->site('Segunda');

        $id = $this->withHeaders($this->auth())->postJson('/api/v1/warehouses', [
            'name'    => 'Con estructura',
            'site_id' => $first->id,
            'zones'   => [['name' => 'Ambiente', 'type' => 'ambient']],
        ])->assertCreated()->assertJsonPath('data.site.name', 'Primera')->json('data.id');

        // Un cliente anterior edita sin enviar la sede: se conserva.
        $this->withHeaders($this->auth())->putJson("/api/v1/warehouses/{$id}", ['name' => 'Renombrado'])
            ->assertOk()->assertJsonPath('data.site_id', $first->id);

        $this->withHeaders($this->auth())->putJson("/api/v1/warehouses/{$id}", ['name' => 'Renombrado', 'site_id' => $second->id])
            ->assertOk()->assertJsonPath('data.site_id', $second->id);

        $this->withHeaders($this->auth())->getJson("/api/v1/warehouses?site_id={$second->id}")->assertJsonCount(1, 'data');
        $this->withHeaders($this->auth())->getJson("/api/v1/warehouses?site_id={$first->id}")->assertJsonCount(0, 'data');
    }

    // ── Activos ───────────────────────────────────────────────────────────

    public function test_el_activo_pertenece_a_la_sede_de_su_sitio_tambien_fuera_de_las_instalaciones(): void
    {
        $asset  = $this->createAsset();
        $origin = $asset['site_id'];
        $target = $this->place('Anexo', 'Bodega');

        $this->assertSame($origin, $asset['location']['site_id']);
        $this->assertSame('Clínica', $asset['site']['name']);

        $this->transfer($asset['id'], [
            'type'         => 'relocation',
            'to_place_id'  => $target->id,
            'delivered_by' => $this->padSigner('Entrega'),
            'received_by'  => $this->padSigner('Recibe'),
        ]);
        $this->assertDatabaseHas('assets', ['id' => $asset['id'], 'site_id' => $target->site_id]);

        $this->transfer($asset['id'], [
            'type'                 => 'loan',
            'external_destination' => 'Taller',
            'delivered_by'         => $this->padSigner('Entrega'),
            'received_by'          => $this->padSigner('Recibe'),
        ]);

        $this->withHeaders($this->auth())->getJson("/api/v1/assets/{$asset['id']}")
            ->assertJsonPath('data.site_id', $target->site_id)
            ->assertJsonPath('data.location.site_id', null);
        $this->withHeaders($this->auth())->getJson("/api/v1/assets?site_id={$target->site_id}")->assertJsonCount(1, 'data');
        $this->withHeaders($this->auth())->getJson("/api/v1/assets?site_id={$origin}")->assertJsonCount(0, 'data');
    }

    public function test_no_registra_activos_en_una_sede_inactiva(): void
    {
        $place = $this->place('Cerrada', 'Sitio');
        SiteModel::findOrFail($place->site_id)->update(['is_active' => false]);

        $this->withHeaders($this->auth())->postJson('/api/v1/assets', [
            'name'        => 'Equipo',
            'category_id' => $this->category('MUE')->id,
            'place_id'    => $place->id,
        ])->assertStatus(409);
    }

    private function site(string $name, bool $active = true): SiteModel
    {
        return SiteModel::create(['name' => $name, 'is_active' => $active]);
    }

    private function transfer(int $assetId, array $payload): void
    {
        $this->withHeaders($this->auth())->postJson("/api/v1/assets/{$assetId}/transfers", $payload)->assertCreated();
    }
}
