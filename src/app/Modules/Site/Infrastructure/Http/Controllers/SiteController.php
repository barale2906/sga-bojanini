<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Http\Controllers;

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
 * @group Sedes
 *
 * Sedes de la institución. Cada almacén y cada activo pertenece a una.
 */
class SiteController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly SiteQuery $query,
    ) {}

    /**
     * Listar sedes con sus sitios y número de almacenes y activos.
     *
     * @queryParam search string Nombre o dirección. Example: Cra. 11
     * @queryParam is_active boolean Filtrar por estado. Example: true
     */
    public function index(Request $request): JsonResponse
    {
        $sites = $this->query->list(
            search:     $request->query('search'),
            onlyActive: $request->has('is_active') ? $request->boolean('is_active') : null,
        );

        return $this->success(SiteResource::collection($sites), 'Listado de sedes');
    }

    /** Detalle de una sede. */
    public function show(int $id): JsonResponse
    {
        $site = $this->query->find($id);

        return $site
            ? $this->success(new SiteResource($site), 'Detalle de la sede')
            : $this->error('Sede no encontrada', 404);
    }

    /** Crear sede. */
    public function store(SiteRequest $request, SaveSiteUseCase $useCase): JsonResponse
    {
        $site = $useCase->execute(null, $request->toData());

        return $this->created(new SiteResource($this->query->find($site->getId())), 'Sede creada');
    }

    /** Actualizar sede (sin `is_active` se conserva el estado). */
    public function update(SiteRequest $request, int $id, SaveSiteUseCase $useCase): JsonResponse
    {
        $useCase->execute($id, $request->toData());

        return $this->success(new SiteResource($this->query->find($id)), 'Sede actualizada');
    }

    /** Eliminar una sede sin almacenes, activos ni sitios (409 si los tiene). */
    public function destroy(int $id, DeleteSiteUseCase $useCase): JsonResponse
    {
        $useCase->execute($id);

        return $this->noContent('Sede eliminada');
    }
}
