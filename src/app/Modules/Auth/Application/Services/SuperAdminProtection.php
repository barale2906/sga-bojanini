<?php

declare(strict_types=1);

namespace App\Modules\Auth\Application\Services;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Role;

/**
 * Los permisos de usuarios y roles no bastan para volverse super administrador
 * ni para tomar el control de quien ya lo es.
 */
class SuperAdminProtection
{
    private const ROLE = 'super_administrador';

    /**
     * @param array<int, int|string> $grantedRoleIds roles que se quieren asignar
     *
     * @throws AuthorizationException
     */
    public function assertCanManage(UserModel $actor, ?UserModel $target = null, array $grantedRoleIds = []): void
    {
        if ($actor->hasRole(self::ROLE)) {
            return;
        }

        $grantsRole = Role::whereIn('id', $grantedRoleIds)->where('name', self::ROLE)->exists();

        if ($grantsRole || $target?->hasRole(self::ROLE)) {
            throw new AuthorizationException(
                'Solo un super administrador puede asignar ese rol o modificar a quien lo tiene.'
            );
        }
    }
}
