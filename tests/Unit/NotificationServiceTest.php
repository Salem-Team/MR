<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit test: NotificationService sends SystemNotification (with Notification::fake).
 */
class NotificationServiceTest extends TestCase
{
    #[Test]
    public function notify_sends_system_notification_to_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'n@test.com', 'status' => 'active']);

        NotificationService::notify(
            $user,
            'info',
            'Test Title',
            'Test Message',
            '/dashboard',
            'View',
            null,
            'normal',
            null
        );

        Notification::assertSentTo($user, SystemNotification::class);
    }

    #[Test]
    public function notify_sends_notification_with_correct_data(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'n2@test.com', 'status' => 'active']);

        NotificationService::notify(
            $user,
            'warning',
            'عنوان',
            'رسالة',
            '/path',
            'عرض',
            ['id' => 1],
            'high',
            'tabler-icon'
        );

        Notification::assertSentTo($user, SystemNotification::class, function (SystemNotification $n) {
            return $n->type === 'warning'
                && $n->title === 'عنوان'
                && $n->message === 'رسالة'
                && $n->actionUrl === '/path'
                && $n->actionLabel === 'عرض'
                && $n->priority === 'high'
                && $n->icon === 'tabler-icon'
                && isset($n->meta['id']) && $n->meta['id'] === 1;
        });
    }

    #[Test]
    public function info_helper_sends_info_type(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);

        NotificationService::info($user, 'Info Title', 'Info body', null, null);

        Notification::assertSentTo($user, SystemNotification::class, function (SystemNotification $n) {
            return $n->type === 'info' && $n->title === 'Info Title' && $n->message === 'Info body';
        });
    }

    #[Test]
    public function warning_helper_sends_warning_type(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);

        NotificationService::warning($user, 'Warn Title', 'Warn body', null, null);

        Notification::assertSentTo($user, SystemNotification::class, function (SystemNotification $n) {
            return $n->type === 'warning' && $n->title === 'Warn Title';
        });
    }

    #[Test]
    public function notify_skips_when_user_muted_matching_meta_event(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'status' => 'active',
            'notification_preferences' => ['mute' => ['login_success']],
        ]);

        NotificationService::notify(
            $user,
            'info',
            'Title',
            'Body',
            null,
            null,
            ['event' => 'login_success'],
        );

        Notification::assertNothingSent();
    }
}
