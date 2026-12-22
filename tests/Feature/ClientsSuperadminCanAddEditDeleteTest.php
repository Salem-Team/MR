<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تحقق شديد: السوبر أدمن على /clients يستطيع الإضافة والتعديل والحذف.
 * يتحقق من: الاستجابة 200، وجود can.create/can.edit/can.delete، وإنشاء عميل فعلي.
 */
class ClientsSuperadminCanAddEditDeleteTest extends TestCase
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

    private function superAdmin(): User
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user, 'UserSeeder must create superadmin@admin.com');
        $user->update(['role' => 'superadmin']);
        $role = Role::where('slug', 'superadmin')->first();
        if ($role) {
            $user->syncRoles([$role->id]);
        }
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function superadmin_clients_index_returns_200_and_inertia_has_can_props(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $response = $this->get(route('clients.index', ['page' => 1, 'per_page' => 15]), $this->inertiaHeaders());

        $response->assertOk();

        $parsed = $this->inertiaPageFromTestResponse($response);
        $this->assertSame('Clients/Index', $parsed['component']);
        $props = $parsed['props'];
        $this->assertArrayHasKey('can', $props, 'Page props must include can');
        $can = $props['can'];
        $this->assertIsArray($can, 'can must be an array');
        $this->assertTrue($can['create'] ?? false, 'can.create must be true for superadmin');
        $this->assertTrue($can['edit'] ?? false, 'can.edit must be true for superadmin');
        $this->assertTrue($can['delete'] ?? false, 'can.delete must be true for superadmin');
        $this->assertArrayHasKey('clients', $props);
        $this->assertArrayHasKey('stats', $props);
    }

    #[Test]
    public function superadmin_can_create_client_via_store_and_it_persists(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $payload = [
            'name' => 'عميل تيست إضافة',
            'company' => 'شركة تيست',
            'email' => 'test-add-client@example.com',
            'phone' => '+966500000000',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'address' => 'عنوان',
            'status' => 'active',
        ];

        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', [
            'email' => 'test-add-client@example.com',
            'name' => 'عميل تيست إضافة',
        ]);
    }

    #[Test]
    public function superadmin_can_access_clients_create_page(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $this->get(route('clients.create'))->assertRedirect(route('clients.index', ['new' => 1]));
    }

    #[Test]
    public function superadmin_can_update_client(): void
    {
        $client = Client::create([
            'name' => 'قبل التعديل',
            'email' => 'update-test@example.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin(), 'web');

        $response = $this->put(route('clients.update', $client), [
            'name' => 'بعد التعديل',
            'company' => 'شركة محدثة',
            'email' => 'update-test@example.com',
            'phone' => '+966500000009',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ], $this->inertiaHeaders());

        $this->assertTrue($response->isRedirection() || $response->isSuccessful(), 'Update must redirect or return 2xx');
        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'بعد التعديل',
            'company' => 'شركة محدثة',
        ]);
    }

    #[Test]
    public function superadmin_can_delete_client_soft_delete(): void
    {
        $client = Client::create([
            'name' => 'للحذف',
            'email' => 'delete-test@example.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin(), 'web');

        $response = $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders());

        $this->assertTrue($response->isRedirection() || $response->isSuccessful(), 'Delete must redirect or return 2xx');
        $this->assertSoftDeleted('clients', ['id' => $client->id]);
    }
}
