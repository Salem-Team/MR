<?php

namespace Tests\Feature\Site;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SiteContactInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SiteContactInfoPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function contact_infos_index_is_forbidden_without_view_permission(): void
    {
        $user = User::factory()->create([
            'email' => 'no-site-view-'.uniqid().'@test.com',
            'role' => 'employee',
            'status' => 'active',
            'tenant_id' => 1,
        ]);

        $response = $this->actingAs($user, 'web')->get('/site/contact-infos');
        $response->assertStatus(302);
        $this->assertNotSame('/site/contact-infos', parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    #[Test]
    public function contact_infos_index_is_accessible_with_view_permission(): void
    {
        $viewId = Permission::where('slug', 'site.contact_infos.view')->value('id');
        $this->assertNotNull($viewId);

        $role = Role::create([
            'name' => 'Site Contact View Role',
            'slug' => 'site-contact-view-role-'.uniqid(),
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions([(int) $viewId]);

        $user = User::factory()->create([
            'email' => 'site-view-'.uniqid().'@test.com',
            'role' => 'employee',
            'status' => 'active',
            'tenant_id' => 1,
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web')
            ->get('/site/contact-infos')
            ->assertOk();
    }

    #[Test]
    public function site_contact_update_is_reflected_immediately_on_landing_page(): void
    {
        $requiredPermissionSlugs = [
            'site.contact_infos.view',
            'site.contact_infos.create',
            'site.contact_infos.edit',
        ];
        $permissionIds = Permission::whereIn('slug', $requiredPermissionSlugs)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $this->assertCount(3, $permissionIds);

        $role = Role::create([
            'name' => 'Site Contact Manager Role',
            'slug' => 'site-contact-manager-role-'.uniqid(),
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions($permissionIds);

        $user = User::factory()->create([
            'email' => 'site-manager-'.uniqid().'@test.com',
            'role' => 'employee',
            'status' => 'active',
            'tenant_id' => 1,
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web')
            ->post('/site/contact-infos', [
                'type' => 'phone_mobile',
                'label' => 'الرقم الرئيسي',
                'value' => '01000001111',
                'value_extra' => '201000001111',
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->assertRedirect('/site/contact-infos');

        $item = SiteContactInfo::query()->where('type', 'phone_mobile')->where('value', '01000001111')->first();
        $this->assertNotNull($item);

        $this->actingAs($user, 'web')
            ->put("/site/contact-infos/{$item->id}", [
                'type' => 'phone_mobile',
                'label' => 'الرقم الرئيسي',
                'value' => '01000002222',
                'value_extra' => '201000002222',
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->assertRedirect('/site/contact-infos');

        auth()->guard('web')->logout();

        $landing = $this->get('/');
        $landing->assertOk();
        $landing->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $landing->headers->get('Cache-Control'));
        $landing->assertSee('01000002222');
    }
}
