<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Persistence;

use App\Modules\Site\Domain\Entities\Site;
use App\Modules\Site\Domain\Repositories\SiteRepositoryInterface;
use App\Modules\Site\Domain\ValueObjects\SiteUsage;
use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;

class EloquentSiteRepository implements SiteRepositoryInterface
{
    public function findById(int $id): ?Site
    {
        $model = SiteModel::find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function findByName(string $name): ?Site
    {
        $model = SiteModel::where('name', $name)->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function findDeletedIdByName(string $name): ?int
    {
        return SiteModel::onlyTrashed()->where('name', $name)->value('id');
    }

    public function soleActiveId(): ?int
    {
        $ids = SiteModel::where('is_active', true)->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    public function save(Site $site): Site
    {
        $model = $site->getId() ? SiteModel::withTrashed()->findOrFail($site->getId()) : new SiteModel();

        $model->fill([
            'name'      => $site->getName(),
            'address'   => $site->getAddress(),
            'is_active' => $site->isActive(),
        ]);
        $model->trashed() ? $model->restore() : $model->save();

        return $this->toDomain($model);
    }

    public function delete(int $id): void
    {
        SiteModel::findOrFail($id)->delete();
    }

    public function usage(int $id): SiteUsage
    {
        $site = SiteModel::withCount(['warehouses', 'assets', 'places'])->findOrFail($id);

        return new SiteUsage(
            warehouses: $site->warehouses_count,
            assets:     $site->assets_count,
            places:     $site->places_count,
        );
    }

    private function toDomain(SiteModel $model): Site
    {
        return new Site(
            id:       $model->id,
            name:     $model->name,
            address:  $model->address,
            isActive: (bool) $model->is_active,
        );
    }
}
