<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبار شامل لصفحات العرض والتعديل (show/edit) التي تحتاج معاملات.
 */
class ComprehensiveEndpointsTest extends TestCase
{
    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin user must exist after seeding');
    }

    #[Test]
    public function clients_show_and_edit_respond_with_valid_client(): void
    {
        $client = Client::create([
            'name' => 'Test Client Endpoint',
            'email' => 'endpoint@test.com',
            'status' => 'active',
        ]);
        $this->actingAs($this->superadmin, 'web');

        $show = $this->get(route('clients.show', $client), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($show->status(), [200, 302, 404, 409]);

        $edit = $this->get(route('clients.edit', $client), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($edit->status(), [200, 302, 404, 409]);
    }

    #[Test]
    public function roles_show_and_edit_respond_with_valid_role(): void
    {
        $role = Role::first();
        if (! $role) {
            $this->markTestSkipped('No role in database');
        }
        $this->actingAs($this->superadmin, 'web');

        $this->assertContains(
            $this->get(route('roles.show', $role), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json'])->status(),
            [200, 302, 404, 409]
        );
        $this->assertContains(
            $this->get(route('roles.edit', $role), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json'])->status(),
            [200, 302, 404, 409]
        );
    }

    #[Test]
    public function clients_store_redirects_to_show(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $payload = [
            'name' => 'عميل اختبار API',
            'email' => 'api-test-'.uniqid().'@test.com',
            'phone' => '+201000000000',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ];

        $response = $this->post(route('clients.store'), $payload, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/leads/', $response->headers->get('Location'));
        $this->assertDatabaseHas('clients', ['email' => $payload['email']]);
    }

    #[Test]
    public function clients_update_and_destroy_work(): void
    {
        $client = Client::create([
            'name' => 'عميل للحذف',
            'email' => 'delete-me-'.uniqid().'@test.com',
            'status' => 'active',
        ]);
        $this->actingAs($this->superadmin, 'web');

        $updatePayload = [
            'name' => 'عميل محدث',
            'email' => $client->email,
            'phone' => '+201111111111',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'inactive',
        ];

        $put = $this->put(route('clients.update', $client), $updatePayload, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $put->assertRedirect();
        $client->refresh();
        $this->assertSame('عميل محدث', $client->name);
        $this->assertSame('inactive', $client->status);

        $del = $this->delete(route('clients.destroy', $client), [], [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $del->assertRedirect();
        $this->assertSoftDeleted('clients', ['id' => $client->id]);
    }

    /** Critical list endpoints (Phase 8 — broader API validation) */
    #[Test]
    public function critical_index_routes_respond_without_500(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $allowed = [200, 302, 404, 409];

        $routes = [
            'finance.invoices.index' => [],
            'work.projects.index' => [],
            'hr.employees.index' => [],
        ];

        foreach ($routes as $name => $params) {
            $response = $this->get(route($name, $params), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => 'test',
                'Accept' => 'application/json',
            ]);
            $this->assertContains($response->status(), $allowed, "Route {$name} returned {$response->status()}");
        }
    }
}
