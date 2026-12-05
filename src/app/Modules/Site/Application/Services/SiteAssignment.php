<?php

declare(strict_types=1);

namespace App\Modules\Site\Application\Services;

use App\Modules\Site\Domain\Repositories\SiteRepositoryInterface;
use Illuminate\Validation\ValidationException;

/**
 * Decide a qué sede queda asignado un registro (todo almacén pertenece a una).
 */
class SiteAssignment
{
    public function __construct(
        private readonly SiteRepositoryInterface $sites,
    ) {}

    /**
     * Sin sede solicitada se conserva la actual y, si no la hay, se toma la
     * única activa: así siguen funcionando los clientes que aún no la envían.
     * Una sede inactiva solo se admite si el registro ya pertenecía a ella.
     *
     * @throws ValidationException
     */
    public function resolve(?int $requested, ?int $current = null): int
    {
        if ($requested === null) {
            return $current
                ?? $this->sites->soleActiveId()
                ?? $this->reject('Seleccione la sede. Si no hay ninguna activa, regístrela primero.');
        }

        if ($requested !== $current && $this->sites->findById($requested)?->isActive() !== true) {
            $this->reject('La sede seleccionada no existe o está inactiva.');
        }

        return $requested;
    }

    /** @throws ValidationException */
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['site_id' => [$message]]);
    }
}
