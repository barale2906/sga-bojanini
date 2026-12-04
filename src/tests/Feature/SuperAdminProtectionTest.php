<?php

namespace Tests\Feature;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Quien administra usuarios sin ser super administrador no puede tocar ese rol. */
class SuperAdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Solo un super administrador puede asignar ese rol o modificar a quien lo tiene.';

    private UserModel $superAdmin;
    private UserModel $manager;
    private array $auth;
    private Role $superRole;
    private Role $managerRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\RolesAndPermissionsSeeder']);

        $this->superAdmin  = UserModel::where('email', 'alexanderbarajas@gmail.com')->firstOrFail();
        $this->superRole   = Role::where('name', 'super_administrador')->firstOrFail();
        $this->managerRole = Role::create(['name' => 'gestor', 'guard_name' => 'web']);
        $this->managerRole->givePermissionTo([
            'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.eliminar', 'roles.editar',
        ]);
        $this->manager = $this->user('gestor@example.test');
        $this->manager->assignRole($this->managerRole);
        $this->auth = $this->bearerAuthFor($this->manager);
    }

    public function test_no_crea_usuarios_super_administradores(): void
    {
        $this->postJson('/api/v1/users', $this->payload('nuevo@example.test', [$this->superRole->id]), $this->auth)
            ->assertStatus(403)
            ->assertJsonPath('message', self::MESSAGE);

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.test']);
    }

    public function test_no_concede_el_rol_al_editar_ni_al_asignar_roles(): void
    {
        $target = $this->user('otro@example.test', ['name' => 'Original']);

        $this->putJson("/api/v1/users/{$target->id}", $this->payload($target->email, [$this->superRole->id]), $this->auth)
            ->assertStatus(403);
        $this->postJson("/api/v1/users/{$target->id}/roles", ['role_ids' => [$this->superRole->id]], $this->auth)
            ->assertStatus(403);
        $this->postJson("/api/v1/users/{$this->manager->id}/roles", ['role_ids' => [$this->superRole->id]], $this->auth)
            ->assertStatus(403);

        $this->assertFalse($target->fresh()->hasRole('super_administrador'));
        $this->assertSame('Original', $target->fresh()->name);
        $this->assertFalse($this->manager->fresh()->hasRole('super_administrador'));
    }

    public function test_no_modifica_ni_elimina_a_un_super_administrador(): void
    {
        $password = $this->superAdmin->password;

        $this->putJson(
            "/api/v1/users/{$this->superAdmin->id}",
            $this->payload($this->superAdmin->email, []) + ['password' => 'OtraClave123'],
            $this->auth,
        )->assertStatus(403);
        $this->postJson("/api/v1/users/{$this->superAdmin->id}/roles", ['role_ids' => [$this->managerRole->id]], $this->auth)
            ->assertStatus(403);
        $this->deleteJson("/api/v1/users/{$this->superAdmin->id}", [], $this->auth)->assertStatus(403);

        $this->assertSame($password, $this->superAdmin->fresh()->password);
        $this->assertTrue($this->superAdmin->fresh()->hasRole('super_administrador'));
    }

    public function test_sigue_administrando_a_los_demas_usuarios(): void
    {
        $target = $this->user('otro@example.test');

        $this->putJson("/api/v1/users/{$target->id}", $this->payload($target->email, [$this->managerRole->id]), $this->auth)
            ->assertOk();
        $this->deleteJson("/api/v1/users/{$target->id}", [], $this->auth)->assertOk();
    }

    public function test_un_super_administrador_si_puede_conceder_el_rol(): void
    {
        $this->postJson(
            '/api/v1/users',
            $this->payload('jefe@example.test', [$this->superRole->id]),
            $this->bearerAuthFor($this->superAdmin),
        )->assertCreated();
    }

    public function test_editar_sin_indicar_el_estado_no_reactiva_la_cuenta(): void
    {
        $target = $this->user('inactivo@example.test', ['is_active' => false]);

        $this->putJson("/api/v1/users/{$target->id}", ['name' => 'Cambiado', 'email' => $target->email], $this->auth)
            ->assertOk();

        $this->assertFalse((bool) $target->fresh()->is_active);
    }

    private function user(string $email, array $attributes = []): UserModel
    {
        return UserModel::create($attributes + [
            'name'      => 'Usuario',
            'email'     => $email,
            'password'  => 'Temporal12345',
            'is_active' => true,
        ]);
    }

    private function payload(string $email, array $roleIds): array
    {
        return [
            'name'      => 'Nombre',
            'email'     => $email,
            'password'  => 'Temporal12345',
            'is_active' => true,
            'role_ids'  => $roleIds,
        ];
    }
}
