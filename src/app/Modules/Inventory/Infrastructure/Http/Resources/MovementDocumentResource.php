<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovementDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'document_number'     => $this->document_number,
            'document_type'       => $this->document_type,
            'warehouse_id'        => $this->warehouse_id,
            'warehouse_to_id'     => $this->warehouse_to_id,
            'cost_center_id'      => $this->cost_center_id,
            'service_id'          => $this->service_id,
            'patient_document'    => $this->patient_document,
            'patient_external_id' => $this->patient_external_id,
            'invoice_number'      => $this->invoice_number,
            'entry_temperature'   => $this->entry_temperature,
            'reason'              => $this->reason,
            'movement_date'       => $this->movement_date?->toIso8601String(),
            'user_id'             => $this->user_id,
            'status'              => $this->status instanceof \App\Modules\Inventory\Domain\ValueObjects\MovementStatus
                ? $this->status->value
                : $this->status,
            'created_at'          => $this->created_at?->toIso8601String(),

            // Pendientes de firma: antigüedad, receptor asignado y anulación.
            'days_pending'         => $this->daysPending(),
            'alert_level'          => $this->signatureAlertLevel(),
            'assigned_receiver_id' => $this->assigned_receiver_id,
            'assigned_receiver_name' => $this->relationLoaded('assignedReceiver') ? $this->assignedReceiver?->name : null,
            'delivery_signed'      => $this->relationLoaded('signatures')
                ? $this->signatures->contains('role', 'delivered_by')
                : null,
            'cancelled_at'         => $this->cancelled_at?->toIso8601String(),
            'cancelled_by_name'    => $this->relationLoaded('cancelledBy') ? $this->cancelledBy?->name : null,
            'cancel_reason'        => $this->cancel_reason,

            'warehouse_name'   => $this->relationLoaded('warehouse') && $this->warehouse
                ? $this->warehouse->name
                : null,
            'warehouse_to_name' => $this->relationLoaded('warehouseTo') && $this->warehouseTo
                ? $this->warehouseTo->name
                : null,
            'user_name'        => $this->relationLoaded('user') && $this->user
                ? $this->user->name
                : null,
            'cost_center'      => $this->relationLoaded('costCenter') && $this->costCenter
                ? ['id' => $this->costCenter->id, 'code' => $this->costCenter->code, 'name' => $this->costCenter->name, 'type' => $this->costCenter->type]
                : null,
            'medical_service'  => $this->relationLoaded('medicalService') && $this->medicalService
                ? ['id' => $this->medicalService->id, 'code' => $this->medicalService->code, 'name' => $this->medicalService->name]
                : null,
            'signatures'       => $this->relationLoaded('signatures')
                ? MovementSignatureResource::collection($this->signatures)
                : null,
            'movements'        => $this->relationLoaded('movements')
                ? MovementResource::collection($this->movements)
                : null,
        ];
    }
}
