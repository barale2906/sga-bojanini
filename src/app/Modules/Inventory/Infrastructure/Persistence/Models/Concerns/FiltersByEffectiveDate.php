<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Models\Concerns;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fecha efectiva de un movimiento o comprobante: `movement_date` y, si el
 * registro no la tiene, `created_at`. Todo filtro por periodo debe usarla;
 * filtrar solo por `movement_date` deja por fuera registros sin esa fecha.
 */
trait FiltersByEffectiveDate
{
    public function scopeEffectiveFrom(Builder $query, string $date): Builder
    {
        return $query->whereRaw($this->effectiveDateSql().' >= ?', [Carbon::parse($date)->toDateString()]);
    }

    public function scopeEffectiveTo(Builder $query, string $date): Builder
    {
        return $query->whereRaw($this->effectiveDateSql().' <= ?', [Carbon::parse($date)->toDateString()]);
    }

    private function effectiveDateSql(): string
    {
        $table = $this->getTable();

        return "DATE(COALESCE({$table}.movement_date, {$table}.created_at))";
    }
}
