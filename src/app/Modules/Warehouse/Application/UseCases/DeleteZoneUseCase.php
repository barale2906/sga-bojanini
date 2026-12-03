<?php

declare(strict_types=1);

namespace App\Modules\Warehouse\Application\UseCases;

use App\Modules\Warehouse\Domain\Repositories\ZoneRepositoryInterface;
use App\Modules\Warehouse\Domain\Repositories\WarehouseUsageRepositoryInterface;

class DeleteZoneUseCase
{
    public function __construct(
        private readonly ZoneRepositoryInterface $repository,
        private readonly WarehouseUsageRepositoryInterface $usage,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException('Zona no encontrada.');
        }

        $this->usage->forZone($id)->assertFree('la zona');

        $this->repository->delete($id);
    }
}
