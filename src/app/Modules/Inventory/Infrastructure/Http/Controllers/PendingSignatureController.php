<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Http\Controllers;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Inventory\Application\UseCases\CancelPendingDocumentUseCase;
use App\Modules\Inventory\Application\UseCases\ConfirmMovementUseCase;
use App\Modules\Inventory\Application\UseCases\SignDeliveryUseCase;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Http\Requests\CancelDocumentRequest;
use App\Modules\Inventory\Infrastructure\Http\Requests\SignDeliveryRequest;
use App\Modules\Inventory\Infrastructure\Http\Requests\SignReceptionRequest;
use App\Modules\Inventory\Infrastructure\Http\Resources\MovementDocumentResource;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use App\Modules\Shared\Infrastructure\Http\Traits\ApiResponse;
use App\Modules\Shared\Infrastructure\Http\Traits\ChecksWarehouseAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Gestión de comprobantes sin firmar: listado, firma en dos tiempos y anulación. */
class PendingSignatureController extends Controller
{
    use ApiResponse;
    use ChecksWarehouseAccess;

    private const LIST_RELATIONS = ['warehouse', 'warehouseTo', 'user', 'costCenter', 'medicalService', 'signatures', 'assignedReceiver'];

    private const DETAIL_RELATIONS = [...self::LIST_RELATIONS, 'movements.variant.genericProduct', 'movements.batch'];

    private const MAX_RECEIVERS = 20;

    /** Pendientes de los almacenes del usuario, del más antiguo al más reciente. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id'  => ['nullable', 'integer'],
            'document_type' => ['nullable', 'string', 'max:30'],
            'level'         => ['nullable', 'in:warning,overdue'],
        ]);

        $query = $this->pendingInAllowedWarehouses($request->user())->with(self::LIST_RELATIONS);

        if ($request->filled('warehouse_id')) {
            $this->assertWarehouseAccess($request->user(), $request->integer('warehouse_id'));
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('document_type')) {
            $query->where('document_type', $request->string('document_type'));
        }

        if ($request->filled('level')) {
            $this->olderThan($query, (string) $request->input('level'));
        }

        return $this->paginated(
            $query->orderBy('created_at')->orderBy('id')
                ->paginate($this->perPage($request))
                ->through(fn ($document) => new MovementDocumentResource($document)),
            'Comprobantes pendientes de firma',
        );
    }

    /** Conteos para los avisos visuales del web y la app. */
    public function summary(Request $request): JsonResponse
    {
        $user     = $request->user();
        $seesList = $user->can('stock.ver');
        $count    = fn (?string $level = null) => $seesList
            ? $this->olderThan($this->pendingInAllowedWarehouses($user), $level)->count()
            : 0;

        return $this->success([
            'total'          => $count(),
            'warning'        => $count('warning'),
            'overdue'        => $count('overdue'),
            'assigned_to_me' => $this->assignedTo($user)->count(),
            'warning_days'   => (int) config('sga.pending_signature.warning_days'),
            'overdue_days'   => (int) config('sga.pending_signature.overdue_days'),
        ], 'Resumen de pendientes de firma');
    }

    /** Comprobantes que esperan la firma de recepción del usuario autenticado. */
    public function assignedToMe(Request $request): JsonResponse
    {
        return $this->paginated(
            $this->assignedTo($request->user())->with(self::LIST_RELATIONS)
                ->orderBy('created_at')
                ->paginate($this->perPage($request))
                ->through(fn ($document) => new MovementDocumentResource($document)),
            'Comprobantes por firmar',
        );
    }

    /** Detalle para quien recibe, aunque no tenga acceso al inventario del almacén. */
    public function reception(int $id, Request $request): JsonResponse
    {
        $document = $this->findAssigned($id, $request->user());

        return $this->success(new MovementDocumentResource($document->load(self::DETAIL_RELATIONS)), 'Comprobante por firmar');
    }

    /** Usuarios que pueden ser asignados como receptores. */
    public function receivers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $users = UserModel::where('is_active', true)
            ->whereKeyNot($request->user()->getAuthIdentifier())
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%' . addcslashes($search, '\\%_') . '%'))
            ->orderBy('name')
            ->limit(self::MAX_RECEIVERS)
            ->get(['id', 'name']);

        return $this->success($users->map(fn ($user) => ['id' => $user->id, 'name' => $user->name])->all(), 'Posibles receptores');
    }

    public function signDelivery(int $id, SignDeliveryRequest $request, SignDeliveryUseCase $useCase): JsonResponse
    {
        $this->assertWarehouseAccess($request->user(), (int) MovementDocumentModel::findOrFail($id)->warehouse_id);

        $document = $useCase->execute(
            $id,
            (int) $request->validated('receiver_user_id'),
            $request->deliveredBy(),
            (int) $request->user()->getAuthIdentifier(),
        );

        return $this->success(new MovementDocumentResource($document), 'Comprobante listo para la firma de quien recibe');
    }

    public function signReception(int $id, SignReceptionRequest $request, ConfirmMovementUseCase $useCase): JsonResponse
    {
        $this->findAssigned($id, $request->user());

        $document = $useCase->execute($id, ['received_by' => $request->receivedBy()], (int) $request->user()->getAuthIdentifier());

        return $this->success(new MovementDocumentResource($document), 'Recepción firmada');
    }

    /** Anula un pendiente. Solo quien tiene el permiso y acceso al almacén de origen. */
    public function cancel(int $id, CancelDocumentRequest $request, CancelPendingDocumentUseCase $useCase): JsonResponse
    {
        $this->assertWarehouseAccess($request->user(), (int) MovementDocumentModel::findOrFail($id)->warehouse_id);

        $document = $useCase->execute($id, (int) $request->user()->getAuthIdentifier(), (string) $request->validated('reason'));

        return $this->success(
            new MovementDocumentResource($document->load([...self::DETAIL_RELATIONS, 'cancelledBy'])),
            'Comprobante anulado',
        );
    }

    private function pending(): Builder
    {
        return MovementDocumentModel::query()->where('status', MovementStatus::PENDING_SIGNATURE->value);
    }

    private function pendingInAllowedWarehouses(Authenticatable $user): Builder
    {
        $query      = $this->pending();
        $allowedIds = $this->allowedWarehouseIds($user);

        if ($allowedIds !== null) {
            $query->where(fn ($q) => $q->whereIn('warehouse_id', $allowedIds)->orWhereIn('warehouse_to_id', $allowedIds));
        }

        return $query;
    }

    private function assignedTo(Authenticatable $user): Builder
    {
        return $this->pending()->where('assigned_receiver_id', $user->getAuthIdentifier());
    }

    private function olderThan(Builder $query, ?string $level): Builder
    {
        if ($level === null) {
            return $query;
        }

        $days = (int) config("sga.pending_signature.{$level}_days");

        return $query->whereDate('created_at', '<=', today()->subDays($days));
    }

    /** @throws AuthorizationException si el comprobante no está asignado al usuario */
    private function findAssigned(int $id, Authenticatable $user): MovementDocumentModel
    {
        $document = MovementDocumentModel::findOrFail($id);

        if ((int) $document->assigned_receiver_id !== (int) $user->getAuthIdentifier()) {
            throw new AuthorizationException('Este comprobante no está asignado para su firma.');
        }

        return $document;
    }

    private function perPage(Request $request): int
    {
        return min(
            (int) $request->query('per_page', config('sga.pagination.default_per_page', 25)),
            config('sga.pagination.max_per_page', 100),
        );
    }
}
