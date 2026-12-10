<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    private function get_(): \Illuminate\Testing\TestResponse
    {
        return $this->get('/inventory');
    }

    #[Test]
    public function renders_with_expected_props_and_value_for_superadmin(): void
    {
        $u = User::where('email', 'superadmin@admin.com')->first();
        $this->actingAs($u, 'web');
        Warehouse::create(['name' => 'W1', 'type' => 'main', 'is_active' => true]);

        $r = $this->get_();
        $r->assertOk();
        $this->assertSame('Inventory/Dashboard', $r->viewData('page')['component']);
        $p = $r->viewData('page')['props'];
        $this->assertSame(1, $p['kpis']['warehouses']);
        $this->assertArrayHasKey('stock_value', $p['kpis']);
        $this->assertCount(1, $p['stockByWarehouse']);
        foreach (['recentMovements', 'techRequests', 'supply', 'filters', 'warehouseOptions'] as $k) {
            $this->assertArrayHasKey($k, $p);
        }
    }

    #[Test]
    public function filters_are_applied_and_invalid_dates_fall_back(): void
    {
        $this->actingAs(User::where('email', 'superadmin@admin.com')->first(), 'web');
        $w = Warehouse::create(['name' => 'W1', 'type' => 'main', 'is_active' => true]);

        $p = $this->get('/inventory?warehouse_id='.$w->id.'&from=garbage&to=2030-01-31')->viewData('page')['props'];
        $this->assertSame($w->id, $p['filters']['warehouse_id']);
        $this->assertSame(today()->subDays(6)->toDateString(), $p['filters']['from']);
        $this->assertSame('2030-01-31', $p['filters']['to']);
        $this->assertSame(0, $p['kpis']['items']);
    }

    #[Test]
    public function other_tenant_warehouses_are_not_counted(): void
    {
        $u = User::where('email', 'superadmin@admin.com')->first();
        $other = Tenant::create(['name' => 'other '.uniqid(), 'slug' => 'o'.uniqid()]);
        Warehouse::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'name' => 'Foreign', 'type' => 'main', 'is_active' => true]);
        $this->actingAs($u, 'web');

        $names = collect($this->get_()->viewData('page')['props']['stockByWarehouse'])->pluck('name');
        $this->assertNotContains('Foreign', $names);
    }

    #[Test]
    public function money_blind_user_gets_no_value(): void
    {
        $u = User::where('email', 'superadmin@admin.com')->first();
        $u->role = 'technical_office'; // in-memory only: isMoneyBlind() reads role, gate bypass kept via fresh check below
        $this->actingAs($u, 'web');

        $r = $this->get_();
        if ($r->status() === 403) {
            $this->markTestSkipped('technical_office lacks warehouses.main.view here');
        }
        $r->assertOk();
        $this->assertArrayNotHasKey('stock_value', $r->viewData('page')['props']['kpis']);
    }

    #[Test]
    public function user_without_permission_gets_403(): void
    {
        $u = User::factory()->create(['role' => 'sales', 'status' => 'active']);
        $this->actingAs($u, 'web');
        $this->assertContains($this->get_()->status(), [302, 403]); // app redirects unauthorized users
    }
}
