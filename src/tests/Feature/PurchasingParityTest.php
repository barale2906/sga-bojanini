<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Purchasing\Domain\Services\ApprovalEngine;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalFlowModel;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalRecordModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchasingParityTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private int $roleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\PurchasingSeeder']);

        $admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->first();
        $this->token = $admin->createToken('test', $admin->getAllPermissions()->pluck('name')->toArray())->plainTextToken;
        $this->roleId = Role::where('name', 'super_administrador')->first()->id;
    }

    private function auth(): array
    {
        return ['Authorization' => "Bearer {$this->token}"];
    }

    private function flowPayload(array $overrides = []): array
    {
        return array_merge([
            'name'        => 'Montos altos',
            'entity_type' => 'purchase_order',
            'conditions'  => ['amount_gte' => 1000000],
            'is_active'   => true,
            'steps'       => [['step_order' => 1, 'role_id' => $this->roleId, 'is_required' => true]],
        ], $overrides);
    }

    private function createFlow(array $overrides = []): int
    {
        return $this->withHeaders($this->auth())
            ->postJson('/api/v1/approval-flows', $this->flowPayload($overrides))
            ->assertStatus(201)
            ->json('data.id');
    }

    private function flowUsedFor(float $total): int
    {
        $records = app(ApprovalEngine::class)->initiateApproval('purchase_order', 999, ['total_amount' => $total]);

        return $records[0]->step->approval_flow_id;
    }

    public function test_el_monto_minimo_que_guarda_el_web_se_respeta(): void
    {
        $general = ApprovalFlowModel::orderBy('id')->first()->id;
        $high = $this->createFlow();

        $this->assertSame($general, $this->flowUsedFor(100000));
        $this->assertSame($high, $this->flowUsedFor(2000000));
    }

    public function test_si_ningun_flujo_cumple_se_usa_el_primero_como_antes(): void
    {
        ApprovalFlowModel::query()->delete();
        $high = $this->createFlow();

        $this->assertSame($high, $this->flowUsedFor(5));
    }

    public function test_no_se_elimina_un_flujo_con_aprobaciones(): void
    {
        $flow = $this->createFlow();
        $this->flowUsedFor(2000000);

        $this->withHeaders($this->auth())
            ->deleteJson("/api/v1/approval-flows/{$flow}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertNotNull(ApprovalFlowModel::find($flow));
    }

    public function test_un_flujo_sin_aprobaciones_se_elimina(): void
    {
        $flow = $this->createFlow();

        $this->withHeaders($this->auth())
            ->deleteJson("/api/v1/approval-flows/{$flow}")
            ->assertSuccessful();

        $this->assertNull(ApprovalFlowModel::find($flow));
    }

    public function test_con_aprobaciones_se_puede_desactivar_pero_no_cambiar_los_pasos(): void
    {
        $flow = $this->createFlow();
        $this->flowUsedFor(2000000);
        $records = ApprovalRecordModel::pluck('approval_step_id')->all();

        $this->withHeaders($this->auth())
            ->putJson("/api/v1/approval-flows/{$flow}", $this->flowPayload(['name' => 'Otro nombre', 'is_active' => false]))
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.name', 'Otro nombre');

        $this->assertSame($records, ApprovalRecordModel::pluck('approval_step_id')->all());

        $this->withHeaders($this->auth())
            ->putJson("/api/v1/approval-flows/{$flow}", $this->flowPayload([
                'steps' => [['step_order' => 1, 'role_id' => $this->roleId, 'is_required' => false]],
            ]))
            ->assertStatus(409);
    }

    public function test_sin_aprobaciones_los_pasos_se_reemplazan(): void
    {
        $flow = $this->createFlow();

        $this->withHeaders($this->auth())
            ->putJson("/api/v1/approval-flows/{$flow}", $this->flowPayload([
                'steps' => [['step_order' => 1, 'role_id' => $this->roleId, 'is_required' => false]],
            ]))
            ->assertStatus(200)
            ->assertJsonPath('data.steps.0.is_required', false);
    }
}
