<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Notifications;

use App\Modules\Shared\Infrastructure\Notifications\Concerns\UsesSgaChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/** Resumen diario de los comprobantes sin firmar de los almacenes de un encargado. */
class PendingSignaturesNotification extends Notification
{
    use Queueable;
    use UsesSgaChannels;

    /** Máximo de ítems guardados en la notificación interna (el correo los lista todos). */
    private const MAX_STORED_ITEMS = 100;

    private const TITLE = 'Movimientos sin firmar';

    /**
     * @param  array<int, array<string, mixed>>  $items  Ordenados del más antiguo al más reciente
     */
    public function __construct(
        private readonly array $items,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->sgaChannels(includePush: true);
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type'     => 'pending_signatures',
            'title'    => self::TITLE,
            'message'  => $this->summary(),
            'total'    => count($this->items),
            'items'    => array_slice($this->items, 0, self::MAX_STORED_ITEMS),
            'severity' => $this->overdueCount() > 0 ? 'critical' : 'warning',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(self::TITLE . ': ' . count($this->items))
            ->greeting('Comprobantes pendientes de firma')
            ->line($this->summary());

        foreach ($this->items as $item) {
            $mail->line(sprintf(
                '• %s (%s) en %s: %d días sin firmar. Registró %s%s.',
                $item['document_number'],
                $item['type_label'],
                $item['warehouse_name'],
                $item['days_pending'],
                $item['created_by'] ?? 'usuario desconocido',
                $item['receiver_name'] ? ", debe recibir {$item['receiver_name']}" : '',
            ));
        }

        return $mail->line('Fírmelos o anúlelos desde la sección "Pendientes de firma".');
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return (new FcmMessage(
            notification: new FcmNotification(title: self::TITLE, body: $this->summary()),
        ))->data(['type' => 'pending_signatures']);
    }

    private function summary(): string
    {
        $total   = count($this->items);
        $overdue = $this->overdueCount();
        $days    = (int) config('sga.pending_signature.overdue_days');

        return "{$total} comprobante(s) sin firmar"
            . ($overdue > 0 ? ", {$overdue} con {$days} días o más." : '.');
    }

    private function overdueCount(): int
    {
        return count(array_filter($this->items, fn (array $item) => $item['level'] === 'overdue'));
    }
}
