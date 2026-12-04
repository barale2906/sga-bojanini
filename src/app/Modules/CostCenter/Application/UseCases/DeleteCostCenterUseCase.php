<?php

declare(strict_types=1);

namespace App\Modules\CostCenter\Application\UseCases;

use App\Modules\Shared\Domain\Services\DeletionBlockers;
use App\Modules\CostCenter\Domain\Repositories\CostCenterRepositoryInterface;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\CostCenterModel;

class DeleteCostCenterUseCase
{
    public function __construct(
        private readonly CostCenterRepositoryInterface $repository,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException("Centro de costo con id {$id} no encontrado.");
        }

        $center = CostCenterModel::findOrFail($id);

        DeletionBlockers::assertNone('el centro de costo', 'tiene', [
            $center->stockMovements()->exists() || $center->movementDocuments()->exists() ? 'movimientos de inventario' : null,
            DeletionBlockers::counted($center->purchaseOrders()->count(), 'orden de compra o gasto registrada', 'órdenes de compra o gasto registradas'),
        ], 'Desactívelo en su lugar.');

        $this->repository->delete($id);
    }
}
