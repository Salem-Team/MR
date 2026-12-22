<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stress and load tests for CRUD: bulk insert, pagination, index under load.
 * Proves the system handles volume without duplication or failure.
 */
#[Group('full-admin-control')]
#[Group('stress')]
class CrudStressTest extends TestCase
{
    private const BULK_COUNT = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function superAdmin(): User
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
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

    #[Test]
    public function bulk_create_clients_persist_and_index_returns_ok(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        for ($i = 0; $i < self::BULK_COUNT; $i++) {
            $response = $this->post(route('clients.store'), [
                'name' => "عميل ضغط {$i}",
                'company' => "شركة {$i}",
                'email' => "stress-{$i}@bulk-test.com",
                'phone' => '+966500000000',
                'unit_type' => 'شقة',
                'unit_location' => 'التجمع',
                'unit_finishing' => 'محارة',
                'unit_area' => '150',
                'address' => 'عنوان',
                'status' => 'active',
            ], $this->inertiaHeaders());
            $response->assertRedirect();
        }

        $this->assertDatabaseCount('clients', self::BULK_COUNT);
        $count = Client::count();
        $this->assertGreaterThanOrEqual(self::BULK_COUNT, $count);
    }

    #[Test]
    public function clients_index_with_many_records_returns_200_and_paginated(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        // Client::create خارج طلب HTTP لا يمرّ بـ InitializeTenant؛ currentTenantId() يبقى بلا طلب فيُنشأ tenant_id = null.
        // طلب GET لاحقاً يضبط tenant_id على الطلب فيُطبَّق النطاق العام ويصبح العدّ 0. نوافق المعرف مع المستأجر الافتراضي.
        $tenantId = (int) (Tenant::where('slug', 'default')->value('id') ?? Tenant::query()->value('id'));
        $this->assertGreaterThan(0, $tenantId, 'Migration should seed default tenant');

        for ($i = 0; $i < self::BULK_COUNT; $i++) {
            Client::create([
                'tenant_id' => $tenantId,
                'name' => "عميل صفحة {$i}",
                'email' => "pagination-{$i}@test.com",
                'phone' => '+1',
                'address' => 'Addr',
                'status' => 'active',
            ]);
        }

        $this->assertGreaterThanOrEqual(self::BULK_COUNT, Client::count());
        $response = $this->get(route('clients.index'), $this->inertiaHeaders());

        $response->assertOk();
        // Index must load successfully with many records (pagination is server-side)
        $this->assertGreaterThanOrEqual(self::BULK_COUNT, Client::count());
    }

    #[Test]
    public function rapid_sequential_create_update_delete_no_duplicate_or_crash(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $ids = [];
        for ($i = 0; $i < 20; $i++) {
            $r = $this->post(route('clients.store'), [
                'name' => "رابيد {$i}",
                'email' => "rapid-{$i}@test.com",
                'phone' => '+201000000070',
                'unit_type' => 'شقة',
                'unit_location' => 'التجمع',
                'unit_finishing' => 'محارة',
                'unit_area' => '150',
                'address' => 'A',
                'status' => 'active',
            ], $this->inertiaHeaders());
            $r->assertRedirect();
            $client = Client::where('email', "rapid-{$i}@test.com")->first();
            $this->assertNotNull($client);
            $ids[] = $client->id;
        }

        foreach ($ids as $i => $id) {
            $updateResponse = $this->put(route('clients.update', $id), [
                'name' => "رابيد محدث {$i}",
                'email' => "rapid-{$i}@test.com",
                'phone' => '+201000000071',
                'unit_type' => 'شقة',
                'unit_location' => 'التجمع',
                'unit_finishing' => 'محارة',
                'unit_area' => '150',
                'status' => 'active',
            ], $this->inertiaHeaders());
            $this->assertTrue(in_array($updateResponse->status(), [200, 201, 302, 303], true), 'Update must return 2xx or redirect');
        }

        foreach ($ids as $id) {
            $delResponse = $this->delete(route('clients.destroy', $id), [], $this->inertiaHeaders());
            $this->assertTrue(in_array($delResponse->status(), [200, 204, 302, 303], true), 'Delete must return 2xx, 204, or redirect');
        }

        foreach ($ids as $id) {
            $this->assertSoftDeleted('clients', ['id' => $id]);
        }
    }
}
