<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalFlowModel;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalStepModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bajas y cambios de usuarios y roles que dejarían el sistema inconsistente. */
class UsersRolesParityTest extends TestCase
{
    use RefreshDatabase;

    private UserModel $admin;
    private array $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);

        $this->admin = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->auth  = $this->bearerAuthFor($this->admin);
    }

    public function test_un_rol_usado_en_un_flujo_de_aprobacion_no_se_elimina(): void
    {
        $role = Role::create(['name' => 'revisor', 'guard_name' => 'web']);
        $flow = ApprovalFlowModel::create(['name' => 'Flujo', 'entity_type' => 'purchase_order', 'is_active' => true]);
        ApprovalStepModel::create(['approval_flow_id' => $flow->id, 'role_id' => $role->id, 'step_order' => 1]);

        $this->deleteJson("/api/v1/roles/{$role->id}", [], $this->auth)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar un rol que aprueba en un flujo de aprobación.');

        $this->assertNotNull(Role::find($role->id));
    }

    public function test_un_rol_sin_uso_se_elimina(): void
    {
        $role = Role::create(['name' => 'sobrante', 'guard_name' => 'web']);

        $this->deleteJson("/api/v1/roles/{$role->id}", [], $this->auth)->assertOk();
    }

    public function test_el_rol_super_administrador_no_se_renombra_ni_se_elimina(): void
    {
        $role = Role::where('name', 'super_administrador')->firstOrFail();

        $this->putJson("/api/v1/roles/{$role->id}", ['name' => 'jefe'], $this->auth)->assertStatus(409);
        $this->deleteJson("/api/v1/roles/{$role->id}", [], $this->auth)->assertStatus(409);
        $this->assertSame('super_administrador', $role->fresh()->name);

        // Sus permisos sí se pueden volver a guardar con el mismo nombre.
        $this->putJson("/api/v1/roles/{$role->id}", ['name' => 'super_administrador'], $this->auth)->assertOk();
    }

    public function test_nadie_elimina_su_propia_cuenta(): void
    {
        $this->deleteJson("/api/v1/users/{$this->admin->id}", [], $this->auth)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No puede eliminar su propia cuenta.');

        $this->assertNotNull(UserModel::find($this->admin->id));
    }
}
