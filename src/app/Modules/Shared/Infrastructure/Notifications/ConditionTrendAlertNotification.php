<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Notifications;

use App\Modules\Shared\Infrastructure\Notifications\Concerns\UsesSgaChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Resumen de los sensores en los que un mismo análisis detectó tendencia. */
class ConditionTrendAlertNotification extends Notification
{
    use Queueable;
    use UsesSgaChannels;

    /**
     * @param array<int, array{sensor_code: string, direction: string, confidence: string}> $trends
     */
    public function __construct(
        private readonly array $trends,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->sgaChannels();
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type'    => 'condition_trend_alert',
            'title'   => 'Tendencias en sensores',
            'message' => count($this->trends) === 1
                ? $this->line($this->trends[0])
                : count($this->trends) . ' sensores con tendencia detectada.',
            'total'   => count($this->trends),
            'items'   => $this->trends,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Tendencias detectadas: ' . count($this->trends) . ' sensor(es)')
            ->greeting('Tendencias en sensores');

        foreach ($this->trends as $trend) {
            $mail->line('• ' . $this->line($trend));
        }

        return $mail;
    }

    private function line(array $trend): string
    {
        return "Sensor {$trend['sensor_code']}: tendencia {$trend['direction']} (confianza: {$trend['confidence']}).";
    }
}
