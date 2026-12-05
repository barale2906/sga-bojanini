<?php

declare(strict_types=1);

namespace App\Modules\Auth\Application\Services;

use App\Modules\Shared\Infrastructure\Persistence\References;

/**
 * Un usuario con operaciones a su nombre no se elimina: se desactiva. No
 * cuentan sus asignaciones, dispositivos, firma ni la bitácora de auditoría.
 */
class UserDeletionGuard
{
    private const OPERATIONS = [
        'movement_documents' => ['user_id', 'assigned_receiver_id', 'cancelled_by'],
        'stock_movements' => ['user_id'],
        'movement_signatures' => ['user_id'],
        'kit_transactions' => ['user_id'],
        'consumption_records' => ['user_id'],
        'import_logs' => ['user_id'],
        'purchase_orders' => ['created_by'],
        'consolidated_purchase_orders' => ['created_by'],
        'purchase_order_payments' => ['registered_by'],
        'approval_records' => ['user_id'],
        'patient_procedure_records' => ['created_by_user_id', 'approved_by_user_id', 'billed_by_user_id'],
        'patient_clinical_evolutions' => ['user_id'],
        'procedure_prices' => ['loaded_by_user_id'],
        'sensor_readings' => ['user_id'],
        'sensor_calibration_certificates' => ['uploaded_by'],
        'assets' => ['created_by', 'responsible_id'],
        'asset_comments' => ['user_id'],
        'asset_documents' => ['uploaded_by'],
        'asset_movements' => ['user_id'],
        'asset_signatures' => ['user_id'],
        'asset_location_history' => ['assigned_by'],
        'asset_maintenance_plans' => ['created_by', 'technician_id'],
        'asset_maintenances' => ['created_by', 'technician_id', 'registered_by', 'cancelled_by'],
        'asset_transfers' => ['requested_by', 'from_responsible_id', 'to_responsible_id', 'cancelled_by'],
    ];

    /** @throws \DomainException si tiene registros */
    public function assertNoRecords(int $userId): void
    {
        if (References::exists(self::OPERATIONS, [$userId])) {
            throw new \DomainException('No se puede eliminar el usuario porque tiene registros a su nombre. Desactívelo en su lugar.');
        }
    }
}
