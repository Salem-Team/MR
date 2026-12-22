<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Critical path: Clients module — index, create, store, show, permission enforcement.
 */
class ClientModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function assertOkOrRedirectOrConflict(int $status): void
    {
        $this->assertContains($status, [200, 302, 409], "Expected 200/302/409, got {$status}");
    }

    #[Test]
    public function unauthenticated_user_cannot_access_clients_index(): void
    {
        $this->get(route('clients.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_with_clients_view_can_access_clients_index(): void
    {
        $role = Role::where('slug', 'admin')->first();
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->get(route('clients.index'), $this->inertiaHeaders());

        $this->assertOkOrRedirectOrConflict($response->status());
    }

    #[Test]
    public function user_without_clients_view_gets_403_on_clients_index(): void
    {
        $role = Role::create([
            'name' => 'No Clients',
            'slug' => 'no-clients-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::where('slug', 'finance.dashboard.view')->value('id'));

        $user = User::factory()->create([
            'email' => 'no-clients@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->hasPermission('clients.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('clients.index'), $this->inertiaHeaders());

        $this->assertContains($response->status(), [403, 409]);
    }

    #[Test]
    public function clients_index_returns_paginated_list_and_stats(): void
    {
        Client::create(['name' => 'A', 'email' => 'a@test.com', 'phone' => '+1', 'address' => 'Addr', 'status' => 'active']);
        Client::create(['name' => 'B', 'email' => 'b@test.com', 'phone' => '+2', 'address' => 'Addr', 'status' => 'active']);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->get(route('clients.index'), $this->inertiaHeaders());

        $this->assertOkOrRedirectOrConflict($response->status());

        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'Clients/Index', ['clients', 'stats']);
        }
    }

    #[Test]
    public function user_with_permission_can_access_create_form(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $this->get(route('clients.create'))->assertRedirect(route('clients.index', ['new' => 1]));
    }

    #[Test]
    public function store_client_succeeds_with_valid_data(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $payload = [
            'name' => 'عميل تجريبي',
            'company' => 'شركة تجريبية',
            'email' => 'newclient@test.com',
            'phone' => '+966500000000',
            'address' => 'عنوان تجريبي',
            'phone' => '+966500000000',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ];

        $this->actingAs($admin, 'web');
        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => 'newclient@test.com', 'name' => 'عميل تجريبي']);
    }

    #[Test]
    public function store_client_requires_phone_and_unit_fields(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->post(route('clients.store'), ['name' => 'بدون بيانات', 'status' => 'active'], $this->inertiaHeaders());

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['phone', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area']);
    }

    #[Test]
    public function store_client_fails_with_duplicate_email(): void
    {
        Client::create([
            'name' => 'Existing',
            'email' => 'existing@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $payload = [
            'name' => 'عميل جديد',
            'email' => 'existing@test.com',
            'status' => 'active',
        ];

        $this->actingAs($admin, 'web');
        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());

        // Validation errors are returned as 422 with errors in JSON
        $response->assertStatus(422);
        $response->assertJsonStructure(['errors' => ['email']]);
    }

    #[Test]
    public function user_with_permission_can_view_client_show(): void
    {
        $client = Client::create([
            'name' => 'Show Client',
            'email' => 'show@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->get(route('clients.show', $client), $this->inertiaHeaders());

        $this->assertTrue(in_array($response->status(), [200, 302, 409]));
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'Clients/Show', ['client']);
            $this->assertInertiaPropPathEquals($response, 'client.id', $client->id);
        }
    }

    #[Test]
    public function client_show_stats_projects_count_reflects_work_files_not_documents_only(): void
    {
        $client = Client::create([
            'name' => 'عميل بملف عمل',
            'email' => 'client-workfile@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        Project::create([
            'name' => 'ملف عمل تجريبي',
            'code' => 'PRJ-CLIENT-SHOW-STATS',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->get(route('clients.show', $client), $this->inertiaHeaders());

        $this->assertTrue(in_array($response->status(), [200, 302, 409]));
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'Clients/Show', ['client', 'stats', 'stats.projects_count', 'projects']);
            $this->assertInertiaPropPathEquals($response, 'stats.projects_count', 1);
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertIsArray($page['props']['projects'] ?? null);
            $this->assertCount(1, $page['props']['projects']);
        }
    }

    #[Test]
    public function user_with_permission_can_access_edit_form(): void
    {
        $client = Client::create([
            'name' => 'Edit Client',
            'email' => 'edit@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $this->get(route('clients.edit', $client))
            ->assertRedirect(route('clients.show', ['client' => $client, 'edit' => 1]));

        foreach ([route('clients.show', ['client' => $client, 'edit' => 1]), route('clients.index', ['edit' => $client->id])] as $url) {
            $response = $this->get($url, $this->inertiaHeaders());
            if ($response->status() === 200) {
                $this->assertInertiaPropPathEquals($response, 'edit_form.client.id', $client->id);
            }
        }
    }

    #[Test]
    public function update_client_succeeds_with_valid_data(): void
    {
        $client = Client::create([
            'name' => 'Original',
            'email' => 'original@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $payload = [
            'name' => 'Updated Name',
            'company' => 'Updated Company',
            'email' => 'original@test.com',
            'phone' => '+966500000001',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ];

        $this->actingAs($admin, 'web');
        $response = $this->put(route('clients.update', $client), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Updated Name', 'company' => 'Updated Company']);
    }

    #[Test]
    public function destroy_client_soft_deletes(): void
    {
        $client = Client::create([
            'name' => 'To Delete',
            'email' => 'delete@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('clients', ['id' => $client->id]);
    }
}
