<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserProfileNotificationPreferencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function authenticated_user_can_update_notify_project_chat(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();
        $user->update(['notify_project_chat' => true]);

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => false,
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertFalse((bool) $user->notify_project_chat);
    }

    #[Test]
    public function authenticated_user_can_update_notification_mute_list(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'mute' => ['login_success', 'custom.event'],
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame(['login_success', 'custom.event'], $user->mutedInAppNotificationKeys());
    }

    #[Test]
    public function guest_cannot_update_notification_preferences(): void
    {
        $this->patch(route('user-profile.update-notification-preferences'), [
            'notify_project_chat' => false,
        ])->assertRedirect(route('login'));
    }

    #[Test]
    public function authenticated_user_can_mute_roadmap_notification_keys(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'mute' => ['roadmap_task_completed', 'roadmap_phase_completed'],
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $muted = $user->mutedInAppNotificationKeys();
        $this->assertContains('roadmap_task_completed', $muted);
        $this->assertContains('roadmap_phase_completed', $muted);
    }

    #[Test]
    public function authenticated_user_can_toggle_in_app_notification_sound(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();
        $user->update([
            'notification_preferences' => ['sound' => true, 'mute' => []],
        ]);

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'sound' => false,
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertFalse($user->inAppSoundsEnabled());

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'sound' => true,
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertTrue($user->inAppSoundsEnabled());
    }

    #[Test]
    public function authenticated_user_can_set_in_app_sound_preset(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'sound_preset' => 'chime',
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $prefs = $user->notification_preferences;
        $this->assertIsArray($prefs);
        $this->assertSame('chime', $prefs['sound_preset'] ?? null);
    }

    #[Test]
    public function enabling_sound_removes_in_app_sounds_from_mute_list(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();
        $user->update([
            'notification_preferences' => [
                'sound' => false,
                'mute' => ['in_app_sounds', 'login_success'],
            ],
        ]);

        $this->actingAs($user, 'web');

        $this->from(route('pages.user-profile.tab', ['tab' => 'profile']))
            ->patch(route('user-profile.update-notification-preferences'), [
                'notify_project_chat' => true,
                'notification_preferences' => [
                    'sound' => true,
                ],
            ])
            ->assertRedirect();

        $user->refresh();
        $muted = $user->mutedInAppNotificationKeys();
        $this->assertNotContains('in_app_sounds', $muted);
        $this->assertContains('login_success', $muted);
        $this->assertTrue($user->inAppSoundsEnabled());
    }
}
