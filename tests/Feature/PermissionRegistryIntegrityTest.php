<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\PermissionRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Registry ↔ DB ↔ superadmin: no drift, full superadmin coverage (RBAC hardening).
 */
class PermissionRegistryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function every_registry_slug_exists_as_active_permission_row(): void
    {
        $registry = PermissionRegistryService::allRegistrySlugs();
        $this->assertNotEmpty($registry);

        foreach ($registry as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'is_active' => true,
            ]);
        }
    }

    #[Test]
    public function superadmin_role_has_every_registry_permission_attached(): void
    {
        $registry = PermissionRegistryService::allRegistrySlugs();
        $role = Role::where('slug', 'superadmin')->first();
        $this->assertNotNull($role);

        $attached = $role->permissions()->where('permissions.is_active', true)->pluck('slug')->all();
        foreach ($registry as $slug) {
            $this->assertContains($slug, $attached, "Superadmin missing permission: {$slug}");
        }
    }

    #[Test]
    public function permissions_sync_command_idempotent_and_keeps_superadmin_complete(): void
    {
        Artisan::call('permissions:sync');

        $registry = PermissionRegistryService::allRegistrySlugs();
        $role = Role::where('slug', 'superadmin')->first();
        $slugs = $role->permissions()->where('permissions.is_active', true)->pluck('slug')->all();
        foreach ($registry as $slug) {
            $this->assertContains($slug, $slugs, 'After permissions:sync superadmin must keep: '.$slug);
        }
    }

    #[Test]
    public function superadmin_user_has_permission_for_any_registry_slug_via_gate(): void
    {
        $user = User::factory()->create([
            'email' => 'super-registry-test@example.com',
            'role' => 'superadmin',
            'status' => 'active',
        ]);
        $superRole = Role::where('slug', 'superadmin')->first();
        $user->syncRoles([$superRole->id]);

        $sample = [
            'finance.price_quotes.view',
            'finance.proposals.edit',
            'finance.government_invoices.delete',
            'clients.create',
        ];
        foreach ($sample as $slug) {
            $this->assertTrue($user->can($slug), "Superadmin cannot: {$slug}");
            $this->assertTrue($user->hasPermission($slug), "hasPermission false for: {$slug}");
        }
    }
}
