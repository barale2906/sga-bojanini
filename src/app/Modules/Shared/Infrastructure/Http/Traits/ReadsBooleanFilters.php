<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Http\Traits;

use Illuminate\Http\Request;

/** Filtros de sí/no de la URL, que llegan como texto. */
trait ReadsBooleanFilters
{
    /** Acepta `1`/`0` y `true`/`false`; `null` (sin filtrar) si no llega o llega vacío. */
    protected function booleanFilter(Request $request, string $key): ?bool
    {
        return $request->filled($key) ? $request->boolean($key) : null;
    }
}
