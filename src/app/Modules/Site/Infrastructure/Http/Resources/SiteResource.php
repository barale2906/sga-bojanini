<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Http\Resources;

use App\Modules\Assets\Infrastructure\Http\Resources\AssetPlaceResource;
use App\Modules\Site\Domain\Entities\Site;
use App\Modules\Site\Infrastructure\Persistence\Models\SiteModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $site = $this->resource;

        if ($site instanceof Site) {
            return [
                'id'        => $site->getId(),
                'name'      => $site->getName(),
                'address'   => $site->getAddress(),
                'is_active' => $site->isActive(),
            ];
        }

        /** @var SiteModel $site */
        return [
            'id'               => $site->id,
            'name'             => $site->name,
            'address'          => $site->address,
            'is_active'        => (bool) $site->is_active,
            'warehouses_count' => $this->whenCounted('warehouses'),
            'assets_count'     => $this->whenCounted('assets'),
            'places_count'     => $this->whenCounted('places'),
            'places'           => AssetPlaceResource::collection($this->whenLoaded('places')),
        ];
    }
}
