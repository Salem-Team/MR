<?php

namespace Tests\Feature;

use App\Models\CrmOption;
use App\Models\Tenant;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientAreaOptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html, application/xhtml+xml', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    #[Test]
    public function areas_are_tenant_scoped_and_free_text_unit_location_is_stored(): void
    {
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->actingAs($admin, 'web');

        $mine = 'منطقة '.uniqid();
        CrmOption::create(['tenant_id' => $admin->tenant_id, 'type' => 'area', 'name' => $mine, 'sort_order' => 1, 'is_active' => true]);
        $other = Tenant::create(['name' => 'other '.uniqid(), 'slug' => 'o'.uniqid()]);
        $theirs = 'منطقة غريبة '.uniqid();
        CrmOption::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'type' => 'area', 'name' => $theirs, 'sort_order' => 1, 'is_active' => true]);

        $areas = $this->get(route('clients.index'), array_merge($this->headers(), ['Accept' => 'application/json']))->json('props.areas');
        $this->assertContains($mine, $areas);
        $this->assertNotContains($theirs, $areas);

        $email = 'area-'.uniqid().'@example.com';
        $this->post(route('clients.store'), [
            'name' => 'عميل', 'email' => $email, 'status' => 'active', 'phone' => '+201000000001', 'unit_type' => 'شقة', 'unit_finishing' => 'محارة', 'unit_area' => '150', 'unit_location' => 'نص حر خارج القائمة',
        ], $this->headers())->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => $email, 'unit_location' => 'نص حر خارج القائمة']);
    }
}
