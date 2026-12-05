<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Notifications;

use App\Modules\Shared\Infrastructure\Notifications\Concerns\UsesSgaChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/** Aviso a quien recibe: tiene un comprobante listo para firmar. */
class ReceptionSignatureRequestedNotification extends Notification
{
    use Queueable;
    use UsesSgaChannels;

    private const TITLE = 'Tiene un movimiento por firmar';

    public function __construct(
        private readonly int $documentId,
        private readonly string $documentNumber,
        private readonly string $warehouseName,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->sgaChannels(includePush: true);
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => 'reception_signature_requested',
            'title'       => self::TITLE,
            'message'     => $this->summary(),
            'document_id' => $this->documentId,
            'severity'    => 'info',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(self::TITLE . ': ' . $this->documentNumber)
            ->line($this->summary())
            ->line('Ingrese al sistema y firme la recepción desde "Pendientes de firma".');
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return (new FcmMessage(
            notification: new FcmNotification(title: self::TITLE, body: $this->summary()),
        ))->data(['type' => 'reception_signature_requested', 'document_id' => (string) $this->documentId]);
    }

    private function summary(): string
    {
        return "El comprobante {$this->documentNumber} del almacén {$this->warehouseName} espera su firma de recepción.";
    }
}
