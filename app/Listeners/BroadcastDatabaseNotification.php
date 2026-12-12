<?php

namespace App\Listeners;

use App\Events\UserNotificationReceived;
use App\Http\Controllers\Web\NotificationFeedController;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;

class BroadcastDatabaseNotification
{
    public function handle(NotificationSent $event): void
    {
        if (
            $event->channel !== 'database'
            || ! $event->notifiable instanceof User
            || ! $event->response instanceof DatabaseNotification
        ) {
            return;
        }

        $user = $event->notifiable;
        $notification = $event->response;

        $payload = NotificationFeedController::formatNotification($user, $notification);
        $unreadCount = $user->unreadNotifications()->count();
        $openJobsCount = NotificationFeedController::openJobsCountForUser($user);

        try {
            event(new UserNotificationReceived(
                $user->id,
                $payload,
                $unreadCount,
                $openJobsCount,
            ));
        } catch (\Throwable $e) {
            Log::warning('Reverb notification broadcast failed.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
