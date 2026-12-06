<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SystemSettingAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        SystemSetting::forgetCache();
    }

    private function actingAsSuperAdmin(): self
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function actingAsAdmin(): self
    {
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $role = Role::where('slug', 'admin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    #[Test]
    public function guest_redirected_from_system_settings(): void
    {
        $this->get('/system/settings')->assertRedirect(route('login'));
    }

    #[Test]
    public function superadmin_can_open_system_settings(): void
    {
        $response = $this->actingAsSuperAdmin()->get('/system/settings/general');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('SystemSettings/General')
            ->where('setting.reset_file_numbering_per_branch', false)
            ->where('canEdit', true)
            ->has('numberingPreview')
            ->has('numberingYear'));
    }

    #[Test]
    public function admin_can_open_and_update_system_settings(): void
    {
        $this->actingAsAdmin()
            ->get('/system/settings/general')
            ->assertOk();

        $this->actingAsAdmin()
            ->put('/system/settings', ['reset_file_numbering_per_branch' => true])
            ->assertRedirect();

        $this->assertTrue(SystemSetting::instance()->fresh()->reset_file_numbering_per_branch);
        SystemSetting::forgetCache();
        $this->assertTrue(SystemSetting::resetFileNumberingPerBranch());

        // Toggle back to false (common Inertia/form false payloads).
        $this->actingAsAdmin()
            ->put('/system/settings', ['reset_file_numbering_per_branch' => false])
            ->assertRedirect();
        $this->assertFalse(SystemSetting::instance()->fresh()->reset_file_numbering_per_branch);
        SystemSetting::forgetCache();
        $this->assertFalse(SystemSetting::resetFileNumberingPerBranch());

        $this->actingAsAdmin()
            ->put('/system/settings', ['reset_file_numbering_per_branch' => '0'])
            ->assertRedirect();
        $this->assertFalse(SystemSetting::instance()->fresh()->reset_file_numbering_per_branch);
    }

    #[Test]
    public function default_reset_file_numbering_per_branch_is_false(): void
    {
        $setting = SystemSetting::instance();
        $this->assertFalse((bool) $setting->reset_file_numbering_per_branch);
        $this->assertFalse(SystemSetting::resetFileNumberingPerBranch());
    }
}
