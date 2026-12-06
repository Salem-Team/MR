<?php

namespace App\Jobs;

use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Queued job to notify all users with a given permission.
 * Use when notifying many users so the request returns immediately.
 */
class NotifyUsersWithPermissionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public string $permissionSlug,
        public string $type,
        public string $title,
        public string $message,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?array $meta = null,
        public ?int $excludeUserId = null,
        public string $priority = 'normal',
        public ?string $icon = null,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        NotificationService::notifyUsersWithPermissionSynchronously(
            $this->permissionSlug,
            $this->type,
            $this->title,
            $this->message,
            $this->actionUrl,
            $this->actionLabel,
            $this->meta,
            $this->excludeUserId,
            $this->priority,
            $this->icon,
        );
    }
}
