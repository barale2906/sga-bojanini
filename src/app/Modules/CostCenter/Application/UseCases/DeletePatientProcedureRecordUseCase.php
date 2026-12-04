<?php

declare(strict_types=1);

namespace App\Modules\CostCenter\Application\UseCases;

use App\Modules\CostCenter\Infrastructure\Persistence\Models\PatientProcedureRecordModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\PatientClinicalEvolutionModel;
use App\Modules\Shared\Domain\Services\DeletionBlockers;
use App\Modules\CostCenter\Domain\Repositories\PatientProcedureRecordRepositoryInterface;

class DeletePatientProcedureRecordUseCase
{
    public function __construct(
        private readonly PatientProcedureRecordRepositoryInterface $repository,
    ) {}

    public function execute(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new \DomainException("Registro de procedimiento con id {$id} no encontrado.");
        }

        $record = PatientProcedureRecordModel::findOrFail($id);

        DeletionBlockers::assertNone('el registro', 'tiene', [
            PatientClinicalEvolutionModel::where('patient_procedure_record_id', $id)->exists() ? 'evoluciones clínicas' : null,
            $record->movement_document_id !== null ? 'una salida de inventario asociada' : null,
            $record->billing_status === 'billed' ? 'la facturación registrada' : null,
        ]);

        $this->repository->delete($id);
    }
}
