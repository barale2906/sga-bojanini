<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Auth\Infrastructure\Persistence\Models\UserModel;
use App\Modules\Inventory\Domain\ValueObjects\MovementStatus;
use App\Modules\Inventory\Domain\ValueObjects\MovementType;
use App\Modules\Inventory\Infrastructure\Notifications\PendingSignaturesNotification;
use App\Modules\Inventory\Infrastructure\Persistence\Models\MovementDocumentModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

/**
 * Avisa a los encargados de cada almacén de los comprobantes sin firmar: al
 * cumplir los días de advertencia, al cumplir el plazo y, desde entonces, todos
 * los días hasta que se firmen o anulen. Cada persona recibe UN solo aviso al
 * día con todos los comprobantes que le corresponden.
 */
class CheckPendingSignaturesUseCase
{
    /** @return array{documents: int, recipients: int} */
    public function execute(): array
    {
        $due = $this->dueDocuments();

        if ($due->isEmpty()) {
            return ['documents' => 0, 'recipients' => 0];
        }

        $itemsByUser = [];
        $users       = [];

        foreach ($due->groupBy(fn (array $entry) => $entry['document']->warehouse_id) as $warehouseId => $entries) {
            foreach ($this->managersOf((int) $warehouseId) as $user) {
                $users[$user->id] = $user;

                foreach ($entries as $entry) {
                    $itemsByUser[$user->id][] = $this->toItem($entry['document']);
                }
            }
        }

        $notified = [];

        foreach ($itemsByUser as $userId => $items) {
            usort($items, fn (array $a, array $b) => $b['days_pending'] <=> $a['days_pending']);

            try {
                Notification::send($users[$userId], new PendingSignaturesNotification($items));
                $notified += array_fill_keys(array_column($items, 'document_id'), true);
            } catch (\Throwable $e) {
                // Sin marcar, el aviso se reintenta en la siguiente revisión.
                report($e);
            }
        }

        $due->filter(fn (array $entry) => isset($notified[$entry['document']->id]))
            ->each(fn (array $entry) => $entry['document']->update([
                'signature_alert_stage' => $entry['stage'],
                'signature_alerted_on'  => today()->toDateString(),
            ]));

        return ['documents' => count($notified), 'recipients' => count($itemsByUser)];
    }

    /** @return Collection<int, array{document: MovementDocumentModel, stage: int}> */
    private function dueDocuments(): Collection
    {
        $warning = (int) config('sga.pending_signature.warning_days');
        $overdue = (int) config('sga.pending_signature.overdue_days');

        return MovementDocumentModel::with(['warehouse', 'user', 'assignedReceiver'])
            ->where('status', MovementStatus::PENDING_SIGNATURE->value)
            ->whereDate('created_at', '<=', today()->subDays($warning))
            ->orderBy('created_at')
            ->get()
            ->map(function (MovementDocumentModel $document) use ($warning, $overdue) {
                $days  = (int) $document->daysPending();
                $stage = $days >= $overdue ? $overdue : $warning;

                $reachedStage = $document->signature_alert_stage < $stage;
                $dailyReminder = $days > $overdue
                    && ($document->signature_alerted_on === null || $document->signature_alerted_on->lt(today()));

                return $reachedStage || $dailyReminder ? ['document' => $document, 'stage' => $stage] : null;
            })
            ->filter()
            ->values();
    }

    /** @return Collection<int, UserModel> */
    private function managersOf(int $warehouseId): Collection
    {
        $managers = $this->activeUsersWithRoles((array) config('sga.pending_signature.manager_roles'), $warehouseId);

        return $managers->isNotEmpty()
            ? $managers
            : $this->activeUsersWithRoles((array) config('sga.pending_signature.fallback_roles'));
    }

    /**
     * @param  string[]  $roles
     * @return Collection<int, UserModel>
     */
    private function activeUsersWithRoles(array $roles, ?int $warehouseId = null): Collection
    {
        $existing = Role::whereIn('name', $roles)->pluck('name')->all();

        if ($existing === []) {
            return collect();
        }

        return UserModel::role($existing)
            ->where('is_active', true)
            ->when($warehouseId !== null, fn ($query) => $query->whereHas(
                'warehouses',
                fn ($warehouses) => $warehouses->where('warehouses.id', $warehouseId),
            ))
            ->get();
    }

    /** @return array<string, mixed> */
    private function toItem(MovementDocumentModel $document): array
    {
        return [
            'document_id'     => $document->id,
            'document_number' => $document->document_number,
            'document_type'   => $document->document_type,
            'type_label'      => MovementType::tryFrom((string) $document->document_type)?->label() ?? $document->document_type,
            'warehouse_name'  => $document->warehouse?->name ?? 'Almacén',
            'days_pending'    => $document->daysPending(),
            'level'           => $document->signatureAlertLevel(),
            'created_by'      => $document->user?->name,
            'receiver_name'   => $document->assignedReceiver?->name,
            'created_at'      => $document->created_at?->format('Y-m-d'),
        ];
    }
}
