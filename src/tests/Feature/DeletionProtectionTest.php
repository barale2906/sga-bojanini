<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\CostCenterModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\MedicalServiceModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\PatientProcedureRecordModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Nada con registros atados se elimina: se explica el motivo y se desactiva. */
class DeletionProtectionTest extends TestCase
{
    use RefreshDatabase;

    private UserModel $admin;

    private array $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\CostCenterSeeder']);

        $this->admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->auth = $this->bearerAuthFor($this->admin);
    }

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId([...$values, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function remove(string $path): TestResponse
    {
        return $this->deleteJson("/api/v1/{$path}", [], $this->auth);
    }

    private function user(string $email = 'persona@example.test'): UserModel
    {
        return UserModel::create(['name' => 'Persona', 'email' => $email, 'password' => bcrypt('Clave12345'), 'is_active' => true]);
    }

    private function draftOrder(array $values = []): int
    {
        $supplierId = $this->insert('suppliers', ['name' => 'Proveedor', 'supplier_type' => 'both']);

        return $this->insert('purchase_orders', [
            'supplier_id' => $supplierId, 'code' => 'OC-DEL-1', 'status' => 'draft', 'created_by' => $this->admin->id, ...$values,
        ]);
    }

    private function procedure(): MedicalServiceModel
    {
        $service = MedicalServiceModel::create(['code' => 'SRV-DEL', 'name' => 'Servicio', 'type' => 'service', 'is_active' => true]);

        return MedicalServiceModel::create([
            'code' => 'PRC-DEL', 'name' => 'Procedimiento', 'type' => 'procedure', 'parent_id' => $service->id, 'is_active' => true,
        ]);
    }

    private function record(array $values = []): PatientProcedureRecordModel
    {
        return PatientProcedureRecordModel::create([
            'medical_service_id' => $this->procedure()->id, 'patient_external_id' => 'EXT-1', 'patient_document' => '1000000001',
            'patient_first_name' => 'Paciente', 'patient_last_name' => 'Prueba', 'quantity' => 1, 'unit_price' => 100,
            'total' => 100, 'service_date' => now()->toDateString(), 'is_active' => true, ...$values,
        ]);
    }

    public function test_un_centro_de_costo_con_ordenes_de_compra_no_se_elimina(): void
    {
        $center = CostCenterModel::create(['code' => 'CC-DEL', 'name' => 'Centro', 'type' => 'internal', 'is_active' => true]);
        $this->draftOrder(['cost_center_id' => $center->id]);

        $this->remove("cost-centers/{$center->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el centro de costo porque tiene 1 orden de compra o gasto registrada. Desactívelo en su lugar.');
    }

    public function test_un_centro_de_costo_sin_registros_se_elimina(): void
    {
        $center = CostCenterModel::create(['code' => 'CC-LIBRE', 'name' => 'Libre', 'type' => 'internal', 'is_active' => true]);

        $this->remove("cost-centers/{$center->id}")->assertOk();
    }

    public function test_un_procedimiento_con_plantilla_clinica_no_se_elimina(): void
    {
        $procedure = $this->procedure();
        $this->insert('clinical_templates', ['medical_service_id' => $procedure->id, 'title' => 'Consentimiento', 'content' => 'Texto']);

        $this->remove("medical-services/{$procedure->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar porque tiene una plantilla clínica. Elimine primero la plantilla.');
    }

    public function test_un_registro_con_evoluciones_no_se_elimina(): void
    {
        $record = $this->record();
        $this->insert('patient_clinical_evolutions', [
            'patient_procedure_record_id' => $record->id, 'content' => 'Control', 'user_id' => $this->admin->id,
        ]);

        $this->remove("patient-procedure-records/{$record->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el registro porque tiene evoluciones clínicas.');
    }

    public function test_un_registro_facturado_o_con_salida_de_inventario_no_se_elimina(): void
    {
        $warehouseId = $this->insert('warehouses', ['name' => 'Bodega', 'code' => 'W-DEL']);
        $documentId = DB::table('movement_documents')->insertGetId([
            'document_number' => 'DOC-DEL', 'document_type' => 'exit', 'warehouse_id' => $warehouseId,
            'user_id' => $this->admin->id, 'status' => 'confirmed',
        ]);
        $record = $this->record(['movement_document_id' => $documentId, 'billing_status' => 'billed']);

        $this->remove("patient-procedure-records/{$record->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el registro porque tiene una salida de inventario asociada y la facturación registrada.');
    }

    public function test_un_registro_sin_nada_atado_se_elimina(): void
    {
        $this->remove("patient-procedure-records/{$this->record()->id}")->assertOk();
    }

    public function test_un_usuario_con_registros_no_se_elimina(): void
    {
        $user = $this->user();
        $this->draftOrder(['created_by' => $user->id]);

        $this->remove("users/{$user->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar el usuario porque tiene registros a su nombre. Desactívelo en su lugar.');
    }

    public function test_un_usuario_sin_registros_se_elimina(): void
    {
        $this->remove("users/{$this->user()->id}")->assertOk();
    }

    public function test_un_borrador_con_pagos_no_se_elimina(): void
    {
        $orderId = $this->draftOrder();
        $this->insert('purchase_order_payments', [
            'purchase_order_id' => $orderId, 'amount' => 10, 'payment_date' => now()->toDateString(),
            'payment_method' => 'cash', 'registered_by' => $this->admin->id,
        ]);

        $this->remove("purchase-orders/{$orderId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la orden porque tiene pagos registrados.');
    }

    public function test_un_borrador_sin_registros_se_elimina(): void
    {
        $this->remove("purchase-orders/{$this->draftOrder()}")->assertOk();
    }

    public function test_una_integracion_con_envios_no_se_elimina(): void
    {
        $integrationId = $this->insert('external_integrations', [
            'name' => 'Historia clínica', 'type' => 'clinical_records', 'base_url' => 'https://example.test',
            'auth_type' => 'bearer', 'credentials' => '{}',
        ]);
        DB::table('integration_logs')->insert([
            'integration_id' => $integrationId, 'direction' => 'outbound', 'endpoint' => '/envio', 'method' => 'POST',
        ]);

        $this->remove("integrations/{$integrationId}")->assertStatus(409);
    }
}
