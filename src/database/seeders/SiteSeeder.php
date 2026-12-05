<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Assets\Infrastructure\Persistence\Models\AssetLocationHistoryModel;
use App\Modules\Assets\Infrastructure\Persistence\Models\AssetModel;
use App\Modules\Assets\Infrastructure\Persistence\Models\AssetPlaceModel;
use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sede de la clínica, permisos de sedes y asignación de lo ya registrado
 * (idempotente).
 *
 * Seguro para producción: solo asigna almacenes y activos que todavía no
 * tienen sede, así que repetirlo no mueve nada de lo que se haya organizado
 * después.
 *
 * Ejecutar: php artisan db:seed --class=SiteSeeder
 */
class SiteSeeder extends Seeder
{
    public const CLINIC_NAME = 'Clínica Bojanini';

    public const CLINIC_ADDRESS = 'Cra. 11 #94a-34';

    /** Nombres con los que la clínica pudo registrarse antes como sede de activos. */
    private const CLINIC_ALIASES = [self::CLINIC_NAME, 'Clinica Bojanini', 'Clínica', 'Clinica'];

    public const PERMISSIONS = ['sedes.ver', 'sedes.crear', 'sedes.editar', 'sedes.eliminar'];

    /**
     * Un permiso nuevo de sedes se entrega a los roles que ya hacían lo mismo
     * con almacenes o con los catálogos de activos.
     */
    private const EQUIVALENT_PERMISSIONS = [
        'sedes.ver'      => ['almacenes.ver', 'activos.ver'],
        'sedes.crear'    => ['almacenes.crear', 'activos_catalogos.crear'],
        'sedes.editar'   => ['almacenes.editar', 'activos_catalogos.editar'],
        'sedes.eliminar' => ['almacenes.eliminar', 'activos_catalogos.eliminar'],
    ];

    public function run(): void
    {
        $this->seedPermissions();

        DB::transaction(function () {
            $clinic = $this->clinic();

            $warehouses = WarehouseModel::withTrashed()->whereNull('site_id')->update(['site_id' => $clinic->id]);
            $assets     = $this->assignAssets($clinic);

            $this->command?->info("Sede «{$clinic->name}» ({$clinic->address}): {$warehouses} almacén(es) y {$assets} activo(s) asignados.");
        });
    }

    private function seedPermissions(): void
    {
        $registrar = app()[PermissionRegistrar::class];
        $registrar->forgetCachedPermissions();

        foreach (self::EQUIVALENT_PERMISSIONS as $name => $equivalents) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            // Solo al crearlo: después manda lo que se configure en cada rol.
            if ($permission->wasRecentlyCreated) {
                Role::whereHas('permissions', fn ($q) => $q->whereIn('name', $equivalents))
                    ->get()
                    ->each(fn (Role $role) => $role->givePermissionTo($permission));
            }
        }

        Role::firstOrCreate(['name' => 'super_administrador', 'guard_name' => 'web'])
            ->givePermissionTo(self::PERMISSIONS);

        $registrar->forgetCachedPermissions();
    }

    /** La sede de la clínica: se reconoce por la dirección o por el nombre; si no existe, se crea. */
    private function clinic(): SiteModel
    {
        $site = SiteModel::withTrashed()->where('address', self::CLINIC_ADDRESS)->orderBy('deleted_at')->first()
            ?? SiteModel::withTrashed()->whereIn('name', self::CLINIC_ALIASES)
                ->where(fn ($q) => $q->whereNull('address')->orWhere('address', ''))
                ->orderBy('deleted_at')->first()
            ?? new SiteModel(['name' => self::CLINIC_NAME, 'is_active' => true]);

        $site->address = self::CLINIC_ADDRESS;

        if ($site->trashed()) {
            $site->deleted_at = null;
            $site->is_active  = true;
        }

        $site->save();

        return $site;
    }

    /**
     * Los activos sin sede pertenecen a la clínica, igual que los sitios que
     * ocupan u ocuparon (aunque se hubieran registrado bajo otra sede).
     */
    private function assignAssets(SiteModel $clinic): int
    {
        $assetIds = AssetModel::withTrashed()->whereNull('site_id')->pluck('id');

        if ($assetIds->isEmpty()) {
            return 0;
        }

        $this->movePlaces($this->placeIdsOf($assetIds), $clinic);

        return AssetModel::withTrashed()->whereIn('id', $assetIds)->update(['site_id' => $clinic->id]);
    }

    /** @return Collection<int, int> */
    private function placeIdsOf(Collection $assetIds): Collection
    {
        return AssetModel::withTrashed()->whereIn('id', $assetIds)->pluck('current_place_id')
            ->merge(AssetLocationHistoryModel::whereIn('asset_id', $assetIds)->pluck('place_id'))
            ->filter()
            ->unique()
            ->values();
    }

    private function movePlaces(Collection $placeIds, SiteModel $clinic): void
    {
        AssetPlaceModel::withTrashed()
            ->with('site')
            ->whereIn('id', $placeIds)
            ->where('site_id', '!=', $clinic->id)
            ->orderBy('id')
            ->get()
            ->each(function (AssetPlaceModel $place) use ($clinic) {
                $origin      = $place->site?->name ?? '—';
                $place->name = $this->freeName($place->name, $origin, $clinic);
                $place->site_id = $clinic->id;
                $place->save();

                $this->command?->warn("Sitio «{$place->name}» movido de la sede «{$origin}» a «{$clinic->name}».");
            });
    }

    /** Nombre de sitio libre en la sede destino (también cuentan los eliminados). */
    private function freeName(string $name, string $origin, SiteModel $clinic): string
    {
        $candidate = $name;

        for ($i = 1; AssetPlaceModel::withTrashed()->where('site_id', $clinic->id)->where('name', $candidate)->exists(); $i++) {
            $suffix    = $i === 1 ? " ({$origin})" : " ({$origin} {$i})";
            $candidate = Str::limit($name, max(1, 120 - mb_strlen($suffix)), '') . $suffix;
        }

        return $candidate;
    }
}
