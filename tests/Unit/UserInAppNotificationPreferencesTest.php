<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserInAppNotificationPreferencesTest extends TestCase
{
    #[Test]
    public function accepts_in_app_notification_when_meta_null_or_empty(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['login_success']]]);

        $this->assertTrue($user->acceptsInAppNotification(null));
        $this->assertTrue($user->acceptsInAppNotification([]));
    }

    #[Test]
    public function rejects_when_event_matches_mute_list(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['login_success', 'other']]]);

        $this->assertFalse($user->acceptsInAppNotification(['event' => 'login_success']));
        $this->assertTrue($user->acceptsInAppNotification(['event' => 'invoice_paid']));
    }

    #[Test]
    public function rejects_when_preference_key_or_category_matches(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['billing']]]);

        $this->assertFalse($user->acceptsInAppNotification(['preference_key' => 'billing']));
        $this->assertFalse($user->acceptsInAppNotification(['category' => 'billing']));
    }

    #[Test]
    public function mute_in_app_alias_is_supported(): void
    {
        $user = new User(['notification_preferences' => ['mute_in_app' => ['x']]]);

        $this->assertSame(['x'], $user->mutedInAppNotificationKeys());
        $this->assertFalse($user->acceptsInAppNotification(['event' => 'x']));
    }

    #[Test]
    public function export_complete_event_can_be_muted(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['export_complete']]]);

        $this->assertFalse($user->acceptsInAppNotification([
            'category' => 'export',
            'event' => 'export_complete',
        ]));
    }

    #[Test]
    public function roadmap_notification_events_can_be_muted(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['roadmap_task_completed', 'roadmap_phase_completed']]]);

        $this->assertFalse($user->acceptsInAppNotification(['event' => 'roadmap_task_completed', 'category' => 'roadmap']));
        $this->assertTrue($user->acceptsInAppNotification(['event' => 'roadmap_deadline_missed', 'category' => 'roadmap']));
        $this->assertFalse($user->acceptsInAppNotification(['event' => 'roadmap_phase_completed', 'category' => 'roadmap']));
    }

    #[Test]
    public function in_app_sounds_enabled_by_default(): void
    {
        $user = new User(['notification_preferences' => []]);

        $this->assertTrue($user->inAppSoundsEnabled());
    }

    #[Test]
    public function in_app_sounds_disabled_when_sound_false(): void
    {
        $user = new User(['notification_preferences' => ['sound' => false]]);

        $this->assertFalse($user->inAppSoundsEnabled());
    }

    #[Test]
    public function in_app_sounds_disabled_when_in_app_sounds_muted(): void
    {
        $user = new User(['notification_preferences' => ['mute' => ['in_app_sounds']]]);

        $this->assertFalse($user->inAppSoundsEnabled());
    }
}
