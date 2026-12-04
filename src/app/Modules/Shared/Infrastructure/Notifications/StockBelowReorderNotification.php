<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Notifications;

use App\Modules\Shared\Infrastructure\Notifications\Concerns\UsesSgaChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/** Resumen de los productos que una operación dejó en o bajo su punto de reorden. */
class StockBelowReorderNotification extends Notification
{
    use Queueable;
    use UsesSgaChannels;

    /** Máximo de ítems guardados en la notificación interna (el correo los lista todos). */
    private const MAX_STORED_ITEMS = 100;

    /**
     * @param array<int, array{product_name: string, product_code: string, current_stock: int, reorder_point: int, warehouse_name: string}> $items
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
            'type'     => 'stock_below_reorder',
            'title'    => 'Stock bajo punto de reorden',
            'message'  => $this->summary(),
            'total'    => count($this->items),
            'items'    => array_slice($this->items, 0, self::MAX_STORED_ITEMS),
            'severity' => 'warning',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Stock bajo: ' . count($this->items) . ' producto(s)')
            ->greeting('Stock bajo punto de reorden');

        foreach ($this->items as $item) {
            $mail->line('• ' . $this->line($item));
        }

        return $mail;
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return (new FcmMessage(
            notification: new FcmNotification(
                title: 'Stock bajo punto de reorden',
                body: $this->summary(),
            ),
        ))->data(['type' => 'stock_below_reorder']);
    }

    private function summary(): string
    {
        return count($this->items) === 1
            ? $this->line($this->items[0])
            : count($this->items) . ' productos en o bajo su punto de reorden.';
    }

    private function line(array $item): string
    {
        $code = $item['product_code'] !== '' ? " ({$item['product_code']})" : '';

        return "{$item['product_name']}{$code}: stock {$item['current_stock']}, "
            . "reorden {$item['reorder_point']} — {$item['warehouse_name']}.";
    }
}
