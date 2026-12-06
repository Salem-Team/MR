<?php

namespace App\Notifications;

use App\Enums\NotificationPriority;
use App\Support\NotificationPayloadSanitizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * System notification for dashboard (database channel).
 * Types: success, info, warning, error, activity, system, security.
 * Supports priority (low, normal, high, critical) and optional icon.
 */
class SystemNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public string $type,
        public string $title,
        public string $message,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?array $meta = null,
        public string $priority = NotificationPriority::NORMAL->value,
        public ?string $icon = null,
    ) {
        $this->onQueue('notifications');
        $safe = NotificationPayloadSanitizer::fromStoredArray([
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
            'meta' => $meta,
            'priority' => $priority,
            'icon' => $icon,
        ]);
        $this->type = $safe['type'];
        $this->title = $safe['title'];
        $this->message = $safe['message'];
        $this->actionUrl = $safe['action_url'];
        $this->actionLabel = $safe['action_label'] !== '' ? $safe['action_label'] : null;
        $this->meta = $safe['meta'];
        $this->priority = $safe['priority'];
        $this->icon = $safe['icon'];
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (method_exists($notifiable, 'pushSubscriptions')) {
            try {
                if ($notifiable->pushSubscriptions()->exists()) {
                    $channels[] = WebPushChannel::class;
                }
            } catch (\Throwable) {
                // اتصال/جدول غير متاح — إشعار قاعدة البيانات فقط (لا 500 على الطلب)
            }
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'action_url' => $this->actionUrl,
            'action_label' => $this->actionLabel,
            'meta' => $this->meta ?? [],
            'priority' => $this->priority,
            'icon' => $this->icon,
        ];
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $safeActionUrl = is_string($this->actionUrl) && $this->actionUrl !== '' ? $this->actionUrl : '/notifications/history';

        return (new WebPushMessage)
            ->title($this->title !== '' ? $this->title : 'إشعار جديد')
            ->icon(branding()->faviconAbsoluteUrl())
            ->body($this->message !== '' ? $this->message : 'لديك إشعار جديد')
            ->tag('tenant-notification')
            ->data([
                'url' => $safeActionUrl,
                'notification_id' => $notification->id ?? null,
            ])
            ->action('فتح الإشعار', 'open_notification');
    }
}
