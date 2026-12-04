<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Application\UseCases;

use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalFlowModel;
use App\Modules\Purchasing\Infrastructure\Persistence\Models\ApprovalStepModel;
use Illuminate\Support\Facades\DB;

class UpdateApprovalFlowUseCase
{
    public function execute(int $flowId, array $data): ApprovalFlowModel
    {
        return DB::transaction(function () use ($flowId, $data) {
            $flow = ApprovalFlowModel::findOrFail($flowId);

            $flow->update([
                'name'        => $data['name'],
                'entity_type' => $data['entity_type'],
                'conditions'  => $data['conditions'] ?? null,
                'is_active'   => $data['is_active'] ?? $flow->is_active,
            ]);

            if (isset($data['steps']) && $this->changesSteps($flow, $data['steps'])) {
                $this->replaceSteps($flow, $data['steps']);
            }

            return $flow->fresh('steps.role');
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function changesSteps(ApprovalFlowModel $flow, array $steps): bool
    {
        $signature = static fn (int $order, int $role, bool $required): string => "{$order}:{$role}:" . (int) $required;

        $current = $flow->steps()->get()
            ->map(fn ($step) => $signature($step->step_order, $step->role_id, $step->is_required))
            ->sort()->values()->all();
        $next = collect($steps)
            ->map(fn ($step) => $signature((int) $step['step_order'], (int) $step['role_id'], (bool) ($step['is_required'] ?? true)))
            ->sort()->values()->all();

        return $current !== $next;
    }

    /**
     * Los registros de aprobación apuntan a los pasos: si existen, no se
     * pueden reemplazar.
     *
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function replaceSteps(ApprovalFlowModel $flow, array $steps): void
    {
        if ($flow->hasApprovalRecords()) {
            throw new \DomainException('No se pueden cambiar los pasos de un flujo con aprobaciones registradas. Desactívelo y cree otro.');
        }

        $flow->steps()->delete();

        foreach ($steps as $step) {
            ApprovalStepModel::create([
                'approval_flow_id' => $flow->id,
                'step_order'       => $step['step_order'],
                'role_id'          => $step['role_id'],
                'is_required'      => $step['is_required'] ?? true,
            ]);
        }
    }
}
