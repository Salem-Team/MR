<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stress test: generate many notifications and verify no loss, correct user_id, and API performance.
 */
class NotificationStressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function bulk_notifications_stored_with_correct_recipient_and_no_duplicate_ids(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $count = 150;
        for ($i = 0; $i < $count; $i++) {
            NotificationService::info(
                $user,
                "Title {$i}",
                "Message {$i}",
                null,
                null,
                \App\Enums\NotificationPriority::NORMAL->value
            );
        }

        $stored = DB::table('notifications')->where('notifiable_id', $user->id)->count();
        $this->assertSame($count, $stored, 'All notifications must be stored');

        $ids = DB::table('notifications')->where('notifiable_id', $user->id)->pluck('id');
        $this->assertCount($count, $ids->unique(), 'Notification IDs must be unique');
    }

    #[Test]
    public function notifications_index_paginates_and_returns_correct_total(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        for ($i = 0; $i < 25; $i++) {
            NotificationService::info($user, "T{$i}", "M{$i}", null, null);
        }

        $this->actingAs($user, 'web');
        $res = $this->getJson('/notifications?per_page=10');
        $res->assertStatus(200);
        $data = $res->json();
        $this->assertCount(10, $data['notifications']);
        $this->assertSame(25, $data['pagination']['total']);
        $this->assertSame(3, $data['pagination']['last_page']);
    }
}
