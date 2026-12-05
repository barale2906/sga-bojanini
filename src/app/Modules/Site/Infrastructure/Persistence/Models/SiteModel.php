<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Persistence\Models;

use App\Modules\Assets\Infrastructure\Persistence\Models\AssetModel;
use App\Modules\Assets\Infrastructure\Persistence\Models\AssetPlaceModel;
use App\Modules\Audit\Infrastructure\Traits\Auditable;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteModel extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $table = 'sites';

    protected $fillable = ['name', 'address', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(WarehouseModel::class, 'site_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(AssetModel::class, 'site_id');
    }

    /** Sitios dentro de la sede donde se ubican los activos. */
    public function places(): HasMany
    {
        return $this->hasMany(AssetPlaceModel::class, 'site_id');
    }
}
