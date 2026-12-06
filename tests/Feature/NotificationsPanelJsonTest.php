<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotificationsPanelJsonTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function guest_receives_empty_notifications_json_without_500(): void
    {
        $response = $this->getJson('/notifications?per_page=10');
        $response->assertOk();
        $response->assertJsonPath('unread_count', 0);
        $response->assertJsonPath('notifications', []);
    }

    #[Test]
    public function authenticated_user_receives_structured_notifications_json(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->getJson('/notifications?per_page=10');
        $response->assertOk();
        $response->assertJsonStructure([
            'notifications',
            'unread_count',
            'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
    }
}
