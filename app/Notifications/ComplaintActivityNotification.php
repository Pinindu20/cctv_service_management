<?php

namespace App\Notifications;

use App\Models\Complaint;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ComplaintActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Complaint $complaint,
        private readonly string $title,
        private readonly string $message,
        private readonly string $eventType = 'complaint_updated',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'event_type' => $this->eventType,
            'complaint_id' => $this->complaint->id,
            'complaint_number' => $this->complaint->complaint_number,
            'status' => $this->complaint->current_status?->value,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->message,
            'data' => array_filter([
                'event_type' => $this->eventType,
                'complaint_id' => $this->complaint->id !== null ? (string) $this->complaint->id : null,
                'complaint_number' => $this->complaint->complaint_number ? (string) $this->complaint->complaint_number : null,
                'status' => $this->complaint->current_status?->value,
            ], fn (?string $v): bool => $v !== null && $v !== ''),
        ];
    }
}
