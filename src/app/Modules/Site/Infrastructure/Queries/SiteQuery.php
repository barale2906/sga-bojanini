<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Queries;

use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Lado de lectura de las sedes: listado y ficha con sitios y contadores. */
class SiteQuery
{
    /** @return Collection<int, SiteModel> */
    public function list(?string $search = null, ?bool $onlyActive = null): Collection
    {
        return $this->withDetail($onlyActive)
            ->when($onlyActive !== null, fn ($q) => $q->where('is_active', $onlyActive))
            ->when($search !== null && trim($search) !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%' . trim($search) . '%')
                ->orWhere('address', 'like', '%' . trim($search) . '%')))
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): ?SiteModel
    {
        return $this->withDetail()->find($id);
    }

    private function withDetail(?bool $onlyActivePlaces = null): Builder
    {
        return SiteModel::query()
            ->withCount(['warehouses', 'assets', 'places'])
            ->with(['places' => fn ($q) => $q
                ->when($onlyActivePlaces !== null, fn ($p) => $p->where('is_active', $onlyActivePlaces))
                ->withCount('assets')
                ->orderBy('name')]);
    }
}
