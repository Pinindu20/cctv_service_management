<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly string $eventType,
        public readonly array $context = [],
        public readonly bool $sendEmail = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', FcmChannel::class];

        if ($this->sendEmail && ! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return array_merge($this->context, [
            'title' => $this->title,
            'message' => $this->message,
            'event_type' => $this->eventType,
        ]);
    }

    /**
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcm(object $notifiable): array
    {
        $stringData = ['event_type' => $this->eventType];
        foreach ($this->context as $key => $value) {
            if ($value !== null && is_scalar($value)) {
                $stringData[(string) $key] = (string) $value;
            }
        }

        return [
            'title' => $this->title,
            'body' => $this->message,
            'data' => $stringData,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.($notifiable->name ?? 'User').',')
            ->line($this->message);

        if (! empty($this->context['complaint_number'])) {
            $mail->line('Ticket Reference: '.$this->context['complaint_number']);
        }

        return $mail->line('Please sign in to the portal or mobile app for full details.');
    }
}
