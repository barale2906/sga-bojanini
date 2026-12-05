<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Models;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\CostCenterModel;
use App\Modules\CostCenter\Infrastructure\Persistence\Models\MedicalServiceModel;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Infrastructure\Persistence\Models\Concerns\FiltersByEffectiveDate;
use App\Modules\Warehouse\Infrastructure\Persistence\Models\WarehouseModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MovementDocumentModel extends Model
{
    use FiltersByEffectiveDate;

    public const UPDATED_AT = null;

    protected $table = 'movement_documents';

    protected $fillable = [
        'document_number',
        'document_type',
        'warehouse_id',
        'warehouse_to_id',
        'cost_center_id',
        'service_id',
        'patient_document',
        'patient_external_id',
        'invoice_number',
        'entry_temperature',
        'reason',
        'movement_date',
        'user_id',
        'status',
        'assigned_receiver_id',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
        'signature_alert_stage',
        'signature_alerted_on',
    ];

    protected function casts(): array
    {
        return [
            'status'        => MovementStatus::class,
            'movement_date' => 'datetime',
            'created_at'    => 'datetime',
            'cancelled_at'  => 'datetime',
            'signature_alert_stage' => 'integer',
            'signature_alerted_on'  => 'date',
        ];
    }

    public function assignedReceiver(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'assigned_receiver_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'cancelled_by');
    }

    /** Días calendario que lleva sin firmar; null si no está pendiente. */
    public function daysPending(): ?int
    {
        if ($this->status !== MovementStatus::PENDING_SIGNATURE || $this->created_at === null) {
            return null;
        }

        return (int) abs($this->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }

    /** `warning` u `overdue` según la antigüedad del pendiente; null si aún no amerita aviso. */
    public function signatureAlertLevel(): ?string
    {
        $days = $this->daysPending();

        return match (true) {
            $days === null                                            => null,
            $days >= (int) config('sga.pending_signature.overdue_days') => 'overdue',
            $days >= (int) config('sga.pending_signature.warning_days') => 'warning',
            default                                                   => null,
        };
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(WarehouseModel::class, 'warehouse_id');
    }

    public function warehouseTo(): BelongsTo
    {
        return $this->belongsTo(WarehouseModel::class, 'warehouse_to_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenterModel::class, 'cost_center_id');
    }

    public function medicalService(): BelongsTo
    {
        return $this->belongsTo(MedicalServiceModel::class, 'service_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovementModel::class, 'movement_document_id')->orderBy('id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(MovementSignatureModel::class, 'movement_document_id');
    }
}
