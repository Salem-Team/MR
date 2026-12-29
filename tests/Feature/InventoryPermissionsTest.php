<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPermissionOverride;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryPermissionsTest extends TestCase
{
    private const PAGES = [
        '/inventory/warehouses/movements' => 'warehouses.movements.view',
        '/inventory/warehouses/transfers' => 'warehouses.transfers.view',
        '/inventory/warehouses/damage' => 'warehouses.damage.view',
        '/inventory/supply' => 'warehouses.supply_orders.view',
        '/inventory/reports' => 'warehouses.reports.view',
        '/inventory/reports/export?report=balances' => 'warehouses.reports.export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    /** مستخدم بدور مخصص يحمل الصلاحيات المعطاة فقط. */
    private function userWith(array $slugs): User
    {
        $role = Role::create(['slug' => 'inv_'.uniqid(), 'name' => 'T', 'name_ar' => 'ت', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => $role->slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function warehouse_view_alone_does_not_open_the_guarded_pages(): void
    {
        $this->actingAs($this->userWith(['warehouses.main.view']), 'web');
        foreach (array_keys(self::PAGES) as $url) {
            $this->getJson($url)->assertForbidden(); // الويب العادي يُعاد توجيهه إلى /unauthorized
        }

        $this->actingAs($this->userWith(['warehouses.main.view', ...array_values(self::PAGES)]), 'web');
        foreach (array_keys(self::PAGES) as $url) {
            $this->get($url)->assertOk();
        }
    }

    #[Test]
    public function suppliers_only_user_sees_suppliers_tab_without_orders(): void
    {
        Supplier::create(['name' => 'مورد', 'status' => 'active']);
        $this->actingAs($this->userWith(['warehouses.suppliers.view']), 'web')
            ->get('/inventory/supply?tab=orders')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('tab', 'suppliers')->has('suppliers.data', 1)
                ->has('orders.data', 0)->where('orderStats', null)->has('supplierOptions', 0));
        $this->postJson('/inventory/supply/suppliers', ['name' => 'x', 'status' => 'active'])->assertForbidden();
    }

    #[Test]
    public function assets_tab_data_needs_assets_permission(): void
    {
        $this->actingAs($this->userWith(['warehouses.main.view', 'warehouses.items.view']), 'web')
            ->get('/inventory/items?tab=assets')
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Inventory/Index')->missing('assets'));
    }

    #[Test]
    public function changing_quantity_from_item_card_needs_movement_permission(): void
    {
        $item = InventoryItem::create(['name' => 'أسمنت', 'category' => 'مواد', 'quantity' => 5]);
        $this->actingAs($this->userWith(['warehouses.main.view', 'warehouses.items.view', 'warehouses.items.edit']), 'web');
        $data = ['name' => 'أسمنت أبيض', 'category' => 'مواد'];

        $this->put("/inventory/items/{$item->id}", $data + ['quantity' => 50])->assertSessionHasErrors('quantity');
        $this->assertSame(['أسمنت', 5], [$item->fresh()->name, (int) $item->fresh()->quantity]);

        $this->put("/inventory/items/{$item->id}", $data)->assertSessionHasNoErrors();
        $this->assertSame(['أسمنت أبيض', 5], [$item->fresh()->name, (int) $item->fresh()->quantity]);
        $this->assertSame(0, StockMovement::count());
    }

    #[Test]
    public function migration_grants_new_permissions_to_holders_of_the_old_ones(): void
    {
        $holder = $this->userWith(['warehouses.main.view']);
        $denied = $this->userWith(['warehouses.main.view']);
        UserPermissionOverride::create(['user_id' => $denied->id, 'permission_id' => Permission::where('slug', 'warehouses.main.view')->value('id'), 'granted' => false]);

        $migration = require database_path('migrations/2026_12_12_100000_add_inventory_supply_report_permissions.php');
        $migration->up();
        $migration->up();

        $this->assertTrue($holder->fresh()->can('warehouses.reports.export'));
        $this->assertTrue($holder->fresh()->can('warehouses.suppliers.view'));
        $this->assertTrue($holder->fresh()->can('warehouses.movements.view'));
        $this->assertFalse($holder->fresh()->can('warehouses.suppliers.delete'));
        $this->assertFalse($denied->fresh()->can('warehouses.suppliers.view'));
    }

    #[Test]
    public function items_pages_need_items_view(): void
    {
        $this->actingAs($this->userWith(['warehouses.main.view']), 'web');
        $this->getJson('/inventory/items')->assertForbidden();

        $this->actingAs($this->userWith(['warehouses.main.view', 'warehouses.items.view']), 'web');
        $this->get('/inventory/items')->assertOk();
    }
}
