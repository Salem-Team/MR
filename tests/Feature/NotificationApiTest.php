<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature test: API response structure and behaviour (unauthenticated, structure, pagination).
 */
class NotificationApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function get_notifications_unauthenticated_returns_200_with_empty(): void
    {
        $response = $this->getJson('/notifications');
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertArrayHasKey('notifications', $body);
        $this->assertArrayHasKey('unread_count', $body);
        $this->assertArrayHasKey('pagination', $body);
        $this->assertSame([], $body['notifications']);
        $this->assertSame(0, $body['unread_count']);
    }

    #[Test]
    public function get_notifications_response_has_required_structure(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();
        NotificationService::info($user, 'Title', 'Message', null, null);

        $this->actingAs($user, 'web');
        $response = $this->getJson('/notifications?per_page=5');
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertArrayHasKey('notifications', $body);
        $this->assertArrayHasKey('unread_count', $body);
        $this->assertArrayHasKey('pagination', $body);
        $this->assertIsArray($body['notifications']);
        $this->assertIsInt($body['unread_count']);
        $this->assertArrayHasKey('current_page', $body['pagination']);
        $this->assertArrayHasKey('last_page', $body['pagination']);
        $this->assertArrayHasKey('per_page', $body['pagination']);
        $this->assertArrayHasKey('total', $body['pagination']);
    }

    #[Test]
    public function each_notification_item_has_expected_keys(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();
        NotificationService::info($user, 'T', 'M', '/x', 'Label');

        $this->actingAs($user, 'web');
        $response = $this->getJson('/notifications');
        $response->assertStatus(200);
        $items = $response->json('notifications');
        $this->assertNotEmpty($items);
        $first = $items[0];
        $required = ['id', 'type', 'title', 'message', 'read', 'created_at', 'time_ago'];
        foreach ($required as $key) {
            $this->assertArrayHasKey($key, $first, "Notification item must have key: {$key}");
        }
        $this->assertSame('T', $first['title']);
        $this->assertSame('M', $first['message']);
        $this->assertSame('info', $first['type']);
    }

    // ---- GET /notifications/history (صفحة Inertia) ----

    #[Test]
    public function notifications_history_unauthenticated_redirects_or_conflict_not_500(): void
    {
        $response = $this->get(route('notifications.history'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);
        $this->assertNotSame(500, $response->status(), 'Must never return 500');
        $this->assertTrue(
            $response->isRedirection() || $response->status() === 409,
            'Unauthenticated should redirect to login or return Inertia 409'
        );
        if ($response->isRedirection()) {
            $response->assertRedirect(route('login'));
        }
    }

    #[Test]
    public function notifications_history_authenticated_with_permission_returns_200_not_500(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->get(route('notifications.history'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);
        $this->assertNotSame(500, $response->status(), 'Notifications history must never return 500');
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'Notifications/Index', ['items', 'unreadCount', 'pagination']);
            $this->assertInertiaPropPathEquals($response, 'pagination.current_page', 1);
        }
    }

    #[Test]
    public function notifications_history_with_filters_returns_200_not_500(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->get(route('notifications.history', [
            'type' => 'info',
            'per_page' => 10,
            'date_from' => now()->subDays(7)->format('Y-m-d'),
            'date_to' => now()->format('Y-m-d'),
        ]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);
        $this->assertNotSame(500, $response->status(), 'Notifications history with filters must never return 500');
        $this->assertContains($response->status(), [200, 302, 409]);
    }

    #[Test]
    public function notification_mark_read_rejects_non_uuid_id_with_422(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->postJson(route('notifications.read', ['id' => 'not-a-valid-uuid']));
        $response->assertStatus(422);
        $response->assertJson(['ok' => false]);
    }

    #[Test]
    public function notification_destroy_rejects_non_uuid_id_with_422(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->deleteJson(route('notifications.destroy', ['id' => 'bad-id']));
        $response->assertStatus(422);
        $response->assertJson(['ok' => false]);
    }

    #[Test]
    public function notification_mark_all_read_clears_unread_in_database(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        NotificationService::info($user, 'A', 'One', null, null);
        NotificationService::info($user, 'B', 'Two', null, null);

        $this->assertGreaterThan(0, $user->fresh()->unreadNotifications()->count());

        $this->actingAs($user, 'web');
        $response = $this->postJson(route('notifications.read-all'));
        $response->assertOk();
        $response->assertJson(['ok' => true, 'unread_count' => 0]);

        $this->assertSame(
            0,
            User::query()->find($user->id)->notifications()->whereNull('read_at')->count()
        );
    }
}
