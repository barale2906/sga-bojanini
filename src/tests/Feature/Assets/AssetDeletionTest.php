<?php

namespace Tests\Feature\Assets;

use App\Modules\Assets\Infrastructure\Persistence\Models\AssetMaintenanceModel;
use App\Modules\Catalog\Infrastructure\Persistence\Models\SupplierModel;

/** Un activo o un plan con registros atados no se elimina. */
class AssetDeletionTest extends AssetTestCase
{
    public function test_un_activo_con_comentarios_se_da_de_baja_en_vez_de_eliminarse(): void
    {
        $asset = $this->createAsset('BIO', ['comment' => 'Recibido con golpe']);

        $this->withHeaders($this->auth())->deleteJson("/api/v1/assets/{$asset['id']}")->assertStatus(409);
    }

    public function test_un_activo_sin_registros_se_elimina(): void
    {
        $asset = $this->createAsset();

        $this->withHeaders($this->auth())->deleteJson("/api/v1/assets/{$asset['id']}")->assertOk();
    }

    public function test_un_plan_con_mantenimientos_realizados_no_se_elimina(): void
    {
        $supplier = SupplierModel::create(['name' => 'BioService', 'tax_id' => '900111222', 'is_active' => true, 'supplier_type' => 'both']);
        $asset = $this->createAsset();
        $planId = $this->withHeaders($this->auth())->postJson("/api/v1/assets/{$asset['id']}/maintenance-plans", [
            'maintenance_type' => 'preventive', 'frequency_value' => 6, 'frequency_unit' => 'months',
            'start_date' => now()->addDays(5)->toDateString(), 'performed_by_type' => 'external', 'supplier_id' => $supplier->id,
        ])->assertCreated()->json('data.id');
        AssetMaintenanceModel::where('plan_id', $planId)->firstOrFail()->update(['status' => 'completed']);

        $this->withHeaders($this->auth())->deleteJson("/api/v1/assets/maintenance-plans/{$planId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el plan porque tiene mantenimientos realizados o en curso. Desactívelo en su lugar.');
    }
}
