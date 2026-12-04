<?php

declare(strict_types=1);

namespace App\Modules\Auth\Application\DTOs;

class UserData
{
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $password = null,
        public readonly ?string $phone = null,
        /** null: activa al crear, sin cambios al editar. */
        public readonly ?bool $isActive = null,
        public readonly array $roleIds = [],
    ) {}
}
