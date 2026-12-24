<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientOptionalEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['clients.view', 'clients.create', 'clients.edit', 'leads.view'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');
    }

    #[Test]
    public function leads_can_be_saved_without_email(): void
    {
        foreach (['أ', 'ب'] as $name) {
            $this->post(route('clients.store'), ['name' => $name, 'email' => '', 'status' => 'prospect', 'phone' => '+201000000040', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Client::query()->whereNull('email')->count());

        $client = Client::query()->whereNull('email')->first();
        $this->put(route('clients.update', $client), ['name' => 'ج', 'email' => '', 'status' => 'prospect', 'phone' => '+201000000040', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ج', $client->refresh()->name);
    }

    #[Test]
    public function email_is_optional_for_portal_accounts_too(): void
    {
        $this->post(route('clients.store'), ['name' => 'أ', 'status' => 'prospect', 'phone' => '+201000000041', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150', 'create_portal_account' => true])
            ->assertSessionHasErrors('portal_password')->assertSessionDoesntHaveErrors('email');

        $client = Client::create(['tenant_id' => auth()->user()->tenant_id, 'name' => 'ب', 'email' => 'portal@example.com', 'status' => 'active']);
        $portal = User::factory()->create(['role' => 'client', 'email' => 'portal@example.com', 'tenant_id' => $client->tenant_id]);
        $this->put(route('clients.update', $client), ['name' => 'ب', 'email' => '', 'status' => 'active', 'phone' => '+201000000042', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'])
            ->assertSessionHasNoErrors();
        $this->assertSame('01000000042', $portal->fresh()->email);
    }
}
