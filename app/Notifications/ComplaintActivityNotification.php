<?php

namespace App\Notifications;

use App\Models\Complaint;
use Illuminate\Notifications\Notification;

class ComplaintActivityNotification extends Notification
{
    public function __construct(
        private readonly Complaint $complaint,
        private readonly string $title,
        private readonly string $message,
        private readonly string $eventType = 'complaint_updated',
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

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
}
