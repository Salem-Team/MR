<?php

namespace Tests\Unit;

use App\Jobs\NotifyUsersWithPermissionJob;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotificationFanoutQueueTest extends TestCase
{
    #[Test]
    public function notify_users_with_permission_dispatches_job_when_queue_fanout_enabled(): void
    {
        Queue::fake();
        config(['notifications.permission_fanout_use_queue' => true]);

        NotificationService::notifyUsersWithPermission(
            'notifications.view',
            'info',
            'Title',
            'Body',
        );

        Queue::assertPushed(NotifyUsersWithPermissionJob::class, function (NotifyUsersWithPermissionJob $job) {
            return $job->permissionSlug === 'notifications.view'
                && $job->type === 'info'
                && $job->title === 'Title';
        });
    }

    #[Test]
    public function notify_users_with_permission_does_not_dispatch_when_fanout_disabled(): void
    {
        Queue::fake();
        config(['notifications.permission_fanout_use_queue' => false]);

        NotificationService::notifyUsersWithPermission(
            'notifications.view',
            'info',
            'Title',
            'Body',
        );

        Queue::assertNothingPushed();
    }
}
