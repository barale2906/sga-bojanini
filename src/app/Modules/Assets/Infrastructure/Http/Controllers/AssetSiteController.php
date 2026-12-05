<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Http\Controllers;

use App\Modules\Assets\Application\UseCases\DeleteAssetPlaceUseCase;
use App\Modules\Assets\Application\UseCases\SaveAssetPlaceUseCase;
use App\Modules\Assets\Infrastructure\Http\Requests\AssetPlaceRequest;
use App\Modules\Assets\Infrastructure\Http\Resources\AssetPlaceResource;
use App\Modules\Shared\Infrastructure\Http\Traits\ApiResponse;
use App\Modules\Site\Application\UseCases\DeleteSiteUseCase;
use App\Modules\Site\Application\UseCases\SaveSiteUseCase;
use App\Modules\Site\Infrastructure\Http\Requests\SiteRequest;
use App\Modules\Site\Infrastructure\Http\Resources\SiteResource;
use App\Modules\Site\Infrastructure\Queries\SiteQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * @group Activos — Sedes y sitios
 *
 * Ubicaciones de los activos en dos niveles fijos: Sede → Sitio. Las rutas de
 * sedes se conservan para clientes anteriores; las vigentes son `/v1/sites`.
 */
class AssetSiteController extends Controller
{
    use ApiResponse;

    /**
     * Listar sedes con sus sitios (y número de activos por sitio).
     *
     * @queryParam is_active boolean Solo sedes/sitios activos. Example: true
     */
    public function index(Request $request, SiteQuery $query): JsonResponse
    {
        $sites = $query->list(onlyActive: $request->has('is_active') ? $request->boolean('is_active') : null);

        return $this->success(SiteResource::collection($sites), 'Sedes y sitios');
    }

    public function store(SiteRequest $request, SaveSiteUseCase $useCase): JsonResponse
    {
        return $this->created(new SiteResource($useCase->execute(null, $request->toData())), 'Sede creada');
    }

    public function update(SiteRequest $request, int $id, SaveSiteUseCase $useCase): JsonResponse
    {
        return $this->success(new SiteResource($useCase->execute($id, $request->toData())), 'Sede actualizada');
    }

    public function destroy(int $id, DeleteSiteUseCase $useCase): JsonResponse
    {
        $useCase->execute($id);

        return $this->noContent('Sede eliminada');
    }

    public function storePlace(AssetPlaceRequest $request, SaveAssetPlaceUseCase $useCase): JsonResponse
    {
        return $this->created(new AssetPlaceResource($useCase->execute(null, $request->toData())), 'Sitio creado');
    }

    public function updatePlace(AssetPlaceRequest $request, int $id, SaveAssetPlaceUseCase $useCase): JsonResponse
    {
        return $this->success(new AssetPlaceResource($useCase->execute($id, $request->toData())), 'Sitio actualizado');
    }

    public function destroyPlace(int $id, DeleteAssetPlaceUseCase $useCase): JsonResponse
    {
        $useCase->execute($id);

        return $this->noContent('Sitio eliminado');
    }
}
