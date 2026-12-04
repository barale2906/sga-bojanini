<?php

declare(strict_types=1);

namespace App\Modules\Auth\Infrastructure\Http\Controllers;

use App\Modules\Auth\Application\Services\UserDeletionGuard;
use App\Modules\Auth\Application\DTOs\UserData;
use App\Modules\Auth\Application\Services\SuperAdminProtection;
use App\Modules\Auth\Application\UseCases\CreateUserUseCase;
use App\Modules\Auth\Application\UseCases\UpdateUserUseCase;
use App\Modules\Auth\Infrastructure\Http\Requests\AssignRolesRequest;
use App\Modules\Auth\Infrastructure\Http\Requests\AssignSensorsRequest;
use App\Modules\Auth\Infrastructure\Http\Requests\AssignWarehousesRequest;
use App\Modules\Auth\Infrastructure\Http\Requests\StoreUserRequest;
use App\Modules\Auth\Infrastructure\Http\Requests\UpdateUserRequest;
use App\Modules\Auth\Infrastructure\Http\Resources\UserResource;
use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Monitoring\Domain\Repositories\UserSensorRepositoryInterface;
use App\Modules\Monitoring\Infrastructure\Http\Resources\SensorResource;
use App\Modules\Monitoring\Infrastructure\Persistence\Models\SensorModel;
use App\Modules\Shared\Infrastructure\Http\Traits\ApiResponse;
use App\Modules\Warehouse\Domain\Repositories\UserWarehouseRepositoryInterface;
use App\Modules\Warehouse\Infrastructure\Http\Resources\WarehouseResource;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = UserModel::with('roles.permissions');

        if ($request->has('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->has('role')) {
            $query->role($request->query('role'));
        }

        $perPage = min(
            $request->integer('per_page', config('sga.pagination.default_per_page')),
            config('sga.pagination.max_per_page')
        );

        $users = $query->paginate($perPage);
        $users->through(fn ($user) => (new UserResource($user))->resolve());

        return $this->paginated($users, 'Listado de usuarios');
    }

    public function store(StoreUserRequest $request, CreateUserUseCase $useCase, SuperAdminProtection $protection): JsonResponse
    {
        $protection->assertCanManage($request->user(), grantedRoleIds: $request->validated('role_ids') ?? []);

        $data = new UserData(
            name: $request->validated('name'),
            email: $request->validated('email'),
            password: $request->validated('password'),
            phone: $request->validated('phone'),
            isActive: $request->filled('is_active') ? $request->boolean('is_active') : null,
            roleIds: $request->validated('role_ids', []),
        );

        $user = $useCase->execute($data);

        return $this->created(new UserResource($user), 'Usuario creado exitosamente');
    }

    public function show(int $id): JsonResponse
    {
        $user = UserModel::with('roles.permissions')->find($id);

        if (! $user) {
            return $this->error('Usuario no encontrado', 404);
        }

        return $this->success(new UserResource($user), 'Detalle del usuario');
    }

    public function update(int $id, UpdateUserRequest $request, UpdateUserUseCase $useCase, SuperAdminProtection $protection): JsonResponse
    {
        $protection->assertCanManage($request->user(), UserModel::findOrFail($id), $request->validated('role_ids') ?? []);

        $data = new UserData(
            name: $request->validated('name'),
            email: $request->validated('email'),
            password: $request->validated('password'),
            phone: $request->validated('phone'),
            isActive: $request->filled('is_active') ? $request->boolean('is_active') : null,
            roleIds: $request->validated('role_ids', []),
        );

        $user = $useCase->execute($id, $data);

        return $this->success(new UserResource($user), 'Usuario actualizado exitosamente');
    }

    public function destroy(
        Request $request,
        int $id,
        SuperAdminProtection $protection,
        UserDeletionGuard $guard,
    ): JsonResponse
    {
        $user = UserModel::find($id);

        if (! $user) {
            return $this->error('Usuario no encontrado', 404);
        }

        if ($user->id === $request->user()->id) {
            return $this->error('No puede eliminar su propia cuenta.', 409);
        }

        $protection->assertCanManage($request->user(), $user);
        $guard->assertNoRecords($user->id);

        $user->delete();

        return $this->noContent('Usuario eliminado');
    }

    public function assignRoles(
        int $id,
        AssignRolesRequest $request,
        UserWarehouseRepositoryInterface $warehouseRepository,
        UserSensorRepositoryInterface $sensorRepository,
        SuperAdminProtection $protection,
    ): JsonResponse {
        $user = UserModel::findOrFail($id);
        $protection->assertCanManage($request->user(), $user, $request->validated('role_ids'));
        $roleNames = Role::whereIn('id', $request->validated('role_ids'))->pluck('name')->toArray();
        $user->syncRoles($roleNames);

        if (in_array('super_administrador', $roleNames, true)) {
            $warehouseRepository->syncForUser($id, WarehouseModel::pluck('id')->all());
            $sensorRepository->syncForUser($id, SensorModel::pluck('id')->all());
        }

        $user->load('roles.permissions');

        return $this->success(new UserResource($user), 'Roles asignados exitosamente');
    }

    /**
     * Reemplaza el conjunto completo de almacenes asignados a un usuario.
     *
     * Los usuarios con rol super_administrador igualmente tienen acceso a
     * todos los almacenes (ver WarehouseAccessService); esta asignación
     * aplica al resto de roles, que solo verán/operarán los almacenes aquí
     * indicados.
     */
    public function assignWarehouses(
        int $id,
        AssignWarehousesRequest $request,
        UserWarehouseRepositoryInterface $repository,
        UserSensorRepositoryInterface $sensorRepository,
    ): JsonResponse {
        UserModel::findOrFail($id);
        $warehouseIds = $request->validated('warehouse_ids');
        $repository->syncForUser($id, $warehouseIds);
        $sensorRepository->syncForUserByWarehouses($id, $warehouseIds);

        $user = UserModel::with(['roles.permissions', 'warehouses'])->findOrFail($id);

        return $this->success(new UserResource($user), 'Almacenes asignados exitosamente');
    }

    /** Lista los almacenes asignados a un usuario. */
    public function warehouses(int $id): JsonResponse
    {
        $user = UserModel::with('warehouses')->find($id);

        if (! $user) {
            return $this->error('Usuario no encontrado', 404);
        }

        return $this->success(WarehouseResource::collection($user->warehouses), 'Almacenes asignados al usuario');
    }

    /**
     * Reemplaza el conjunto completo de sensores (equipos de monitoreo)
     * asignados a un usuario.
     *
     * Los usuarios con rol super_administrador igualmente tienen acceso a
     * todos los sensores (ver SensorAccessService); esta asignación aplica al
     * resto de roles, que solo verán/operarán los sensores aquí indicados.
     */
    public function assignSensors(int $id, AssignSensorsRequest $request, UserSensorRepositoryInterface $repository): JsonResponse
    {
        UserModel::findOrFail($id);
        $repository->syncForUser($id, $request->validated('sensor_ids'));

        $user = UserModel::with(['roles.permissions', 'sensors'])->findOrFail($id);

        return $this->success(new UserResource($user), 'Sensores asignados exitosamente');
    }

    /** Lista los sensores (equipos de monitoreo) asignados a un usuario. */
    public function sensors(int $id): JsonResponse
    {
        $user = UserModel::with('sensors')->find($id);

        if (! $user) {
            return $this->error('Usuario no encontrado', 404);
        }

        return $this->success(SensorResource::collection($user->sensors), 'Sensores asignados al usuario');
    }
}
