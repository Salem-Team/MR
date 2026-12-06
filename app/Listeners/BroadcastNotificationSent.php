<?php

namespace App\Listeners;

use App\Events\NotificationBroadcastEvent;
use App\Notifications\SystemNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * After a SystemNotification is sent (e.g. to database), broadcast it for real-time UI.
 */
class BroadcastNotificationSent implements ShouldQueue
{
    public $queue = 'broadcasts';

    public function handle(NotificationSent $event): void
    {
        if (! $event->notification instanceof SystemNotification) {
            return;
        }
        $notifiable = $event->notifiable;
        $user = $notifiable instanceof \App\Models\User ? $notifiable : null;
        if (! $user || ! config('broadcasting.default')) {
            return;
        }
        $n = $event->notification;
        $payload = [
            'type' => $n->type,
            'title' => $n->title,
            'message' => $n->message,
            'action_url' => $n->actionUrl,
            'action_label' => $n->actionLabel,
            'meta' => $n->meta ?? [],
            'priority' => $n->priority,
            'icon' => $n->icon,
        ];
        if ($event->response && is_object($event->response) && isset($event->response->id)) {
            $payload['id'] = $event->response->id;
        }
        NotificationBroadcastEvent::dispatch($user->id, $payload);
    }
}
