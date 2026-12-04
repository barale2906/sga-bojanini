<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Notifications;

use App\Modules\Shared\Infrastructure\Notifications\Concerns\UsesSgaChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/** Resumen de todos los lotes próximos a vencer. */
class BatchExpiringSoonNotification extends Notification
{
    use Queueable;
    use UsesSgaChannels;

    /** Máximo de ítems guardados en la notificación interna (el correo los lista todos). */
    private const MAX_STORED_ITEMS = 100;

    private const CRITICAL_DAYS = 7;

    /**
     * @param array<int, array{product_name: string, batch_number: string, expiry_date: string, days_until_expiry: int, quantity: float, warehouses: string}> $items
     *        Ordenados por fecha de vencimiento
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
            'type'     => 'batch_expiring_soon',
            'title'    => 'Lotes próximos a vencer',
            'message'  => $this->summary(),
            'total'    => count($this->items),
            'items'    => array_slice($this->items, 0, self::MAX_STORED_ITEMS),
            'severity' => $this->items[0]['days_until_expiry'] <= self::CRITICAL_DAYS ? 'critical' : 'warning',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Lotes próximos a vencer: ' . count($this->items))
            ->greeting('Alerta de vencimiento')
            ->line($this->summary());

        foreach ($this->items as $item) {
            $mail->line(sprintf(
                '• %s — lote %s, vence el %s (%s). Quedan %s unidades en %s.',
                $item['product_name'],
                $item['batch_number'],
                $item['expiry_date'],
                $item['days_until_expiry'] === 0 ? 'hoy' : "en {$item['days_until_expiry']} día(s)",
                $item['quantity'],
                $item['warehouses'],
            ));
        }

        return $mail;
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return (new FcmMessage(
            notification: new FcmNotification(
                title: 'Lotes próximos a vencer',
                body: $this->summary(),
            ),
        ))->data(['type' => 'batch_expiring_soon']);
    }

    private function summary(): string
    {
        return count($this->items) . ' lote(s) próximo(s) a vencer.';
    }
}
