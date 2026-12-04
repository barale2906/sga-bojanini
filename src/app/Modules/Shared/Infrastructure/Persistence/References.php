<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Persistence;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Pregunta si alguna fila apunta a un registro, antes de dejar eliminarlo. */
class References
{
    /**
     * @param array<string, array<int, string>> $columns tabla => columnas que apuntan al registro
     * @param array<int, int>                   $ids
     */
    public static function exists(array $columns, array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        foreach ($columns as $table => $names) {
            $found = DB::table($table)
                ->where(function (Builder $query) use ($names, $ids): void {
                    foreach ($names as $name) {
                        $query->orWhereIn($name, $ids);
                    }
                })
                ->exists();

            if ($found) {
                return true;
            }
        }

        return false;
    }
}
