<?php

namespace Tests\Feature\Inventory;

use App\Models\Asset;
use App\Models\Client;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryExcelTest extends TestCase
{
    private const EXPORTS = [
        '/inventory/items/export', '/inventory/warehouses/export', '/inventory/supply/suppliers/export',
        '/assets/export', '/inventory/warehouses/movements/export', '/inventory/returns/export',
    ];

    private User $admin;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        $this->admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->warehouse = Warehouse::create(['tenant_id' => $this->admin->tenant_id, 'name' => 'رئيسي', 'code' => 'W1', 'is_active' => true]);
        $this->actingAs($this->admin, 'web');
    }

    private function item(array $a = []): InventoryItem
    {
        return InventoryItem::create($a + ['name' => 'جبس', 'category' => 'خامات', 'unit' => 'م2', 'quantity' => 10, 'warehouse_id' => $this->warehouse->id]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'tenant_id' => $this->admin->tenant_id, 'status' => 'active']);
    }

    /** يقرأ ملف xlsx من استجابة التحميل. */
    private function sheet($response): array
    {
        $response->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        file_put_contents($path, $response->baseResponse->getFile()->getContent());

        return \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
    }

    /** يرفع ملفاً بعناوين النموذج نفسه + الصفوف المعطاة. */
    private function import(string $base, array $rows)
    {
        $head = $this->sheet($this->get("{$base}/template"))[0];
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $ss->getActiveSheet()->fromArray(array_merge([$head], $rows), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'im').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save($path);

        return $this->post("{$base}/import", ['file' => new UploadedFile($path, 'in.xlsx', null, null, true)]);
    }

    #[Test]
    public function every_export_downloads_and_is_permission_gated(): void
    {
        $this->item();
        foreach (self::EXPORTS as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($this->user('sales'), 'web');
        foreach (self::EXPORTS as $url) {
            $this->getJson($url)->assertForbidden();
            $this->postJson(str_replace('/export', '/import', $url))->assertForbidden();
        }
    }

    #[Test]
    public function items_import_updates_without_touching_quantity_and_creates_with_opening_stock(): void
    {
        $item = $this->item();

        $this->import('/inventory/items', [
            ['', 'جبس', '', '', 'رئيسي', 999, 'ماركة', '', '', '', 20],
            ['', 'أسمنت', 'خامات', 'شيكارة', 'W1', 7],
        ])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame([10, 'ماركة', 'خامات'], [(int) $item->quantity, $item->brand, $item->category]);
        $new = InventoryItem::where('name', 'أسمنت')->firstOrFail();
        $this->assertSame([7, $this->warehouse->id], [(int) $new->quantity, (int) $new->warehouse_id]);
        $this->assertSame(7, (int) StockMovement::where('item_id', $new->id)->sum('quantity'));
    }

    #[Test]
    public function items_import_matches_a_differently_spelled_name_and_keeps_quantity(): void
    {
        $item = $this->item(['name' => 'أسمنت ابيض']);

        $this->import('/inventory/items', [['', 'اسمنت  أبيض', 'خامات', 'م2', 'W1', 7]])->assertSessionHasNoErrors();

        $this->assertSame(['أسمنت ابيض', 10], [$item->refresh()->name, (int) $item->quantity]);
        $this->assertSame(1, InventoryItem::count());
    }

    #[Test]
    public function items_export_round_trips_and_neutralises_formulas(): void
    {
        $item = $this->item(['name' => '=صيغة', 'purchase_price' => 5]);
        $rows = $this->sheet($this->get('/inventory/items/export'));
        $this->assertSame("'=صيغة", $rows[1][1]);

        $this->import('/inventory/items', [$rows[1]])->assertSessionHasNoErrors();
        $this->assertSame(['=صيغة', 10], [$item->refresh()->name, (int) $item->quantity]);
        $this->assertSame(1, InventoryItem::count());
    }

    #[Test]
    public function a_bad_row_rolls_back_the_whole_file_with_its_number(): void
    {
        $this->import('/inventory/items', [
            ['', 'أسمنت', 'خامات', '', 'W1', 7], ['', 'بلا فئة', '', '', '', 1],
        ])->assertSessionHasErrors('file');

        $this->assertStringContainsString('الصف 3', session('errors')->first('file'));
        $this->assertSame(0, InventoryItem::count());
        $this->assertSame(0, StockMovement::count());
    }

    #[Test]
    public function a_file_with_other_columns_is_rejected(): void
    {
        $this->post('/inventory/items/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', "الصنف,المخزن\nجبس,رئيسي\n")])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, InventoryItem::count());
    }

    #[Test]
    public function money_blind_user_neither_exports_nor_imports_prices(): void
    {
        $item = $this->item(['purchase_price' => 5]);
        $blind = $this->user('technical_office');
        $this->assertTrue($blind->isMoneyBlind());
        \App\Models\Role::where('slug', 'technical_office')->firstOrFail()->permissions()->syncWithoutDetaching(
            \App\Models\Permission::whereIn('slug', ['warehouses.main.view', 'warehouses.items.view', 'warehouses.items.create', 'warehouses.items.edit'])->pluck('id')
        );
        $blind->syncRoles([\App\Models\Role::where('slug', 'technical_office')->value('id')]);
        $blind->clearPermissionSlugsCache();
        $this->actingAs($blind, 'web');

        $rows = $this->sheet($this->get('/inventory/items/export'));
        $this->assertNotContains('سعر الشراء', $rows[0]);
        $this->assertCount(10, $rows[0]);

        // ملف بعمود السعر (من نموذج مستخدم آخر) يُرفض
        $this->import('/inventory/items', [['', 'جبس', '', '', '', '', '', '', '', '', 99]])->assertSessionHasErrors('file');
        $this->assertEquals(5, $item->refresh()->purchase_price);
    }

    #[Test]
    public function export_hides_other_tenants_items(): void
    {
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $foreign = Warehouse::create(['tenant_id' => $other->id, 'name' => 'غريب', 'code' => 'X1', 'is_active' => true]);
        $this->item(['name' => 'غريب', 'warehouse_id' => $foreign->id]);

        $this->assertCount(1, $this->sheet($this->get('/inventory/items/export')));
    }

    #[Test]
    public function warehouses_and_suppliers_import_create_and_update(): void
    {
        $this->import('/inventory/warehouses', [
            ['W1', 'الرئيسي الجديد'], ['W2', 'موقع', 'موقع مشروع', '', 5, '', '', 'لا'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('الرئيسي الجديد', $this->warehouse->refresh()->name);
        $w2 = Warehouse::where('code', 'W2')->firstOrFail();
        $this->assertSame(['site', false], [$w2->type, (bool) $w2->is_active]);

        Supplier::create(['name' => 'مورد', 'status' => 'active']);
        $this->import('/inventory/supply/suppliers', [
            ['مورد', "'+201000"], ['جديد', 1000, '', '', '', '', '', 'غير نشط'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('+201000', Supplier::where('name', 'مورد')->value('phone'));
        $this->assertSame('inactive', Supplier::where('name', 'جديد')->value('status'));
        $this->assertSame(2, Supplier::count());
    }

    #[Test]
    public function assets_import_creates_from_stock_and_updates_by_tag(): void
    {
        $item = $this->item();

        $this->import('/assets', [['T-1', 'جبس', '', '', 'جديد']])->assertSessionHasNoErrors();
        $this->assertSame(9, (int) $item->refresh()->quantity);

        $this->import('/assets', [['T-1', '', '', '', '', 'صيانة', '', 'الورشة']])->assertSessionHasNoErrors();
        $asset = Asset::firstOrFail();
        $this->assertSame(['maintenance', 'new', 'الورشة'], [$asset->status, $asset->condition, $asset->location]);
        $this->assertSame([1, 9], [Asset::count(), (int) $item->refresh()->quantity]);
    }

    #[Test]
    public function movements_and_returns_import_use_the_manual_rules(): void
    {
        $item = $this->item();
        $client = Client::create(['tenant_id' => $this->admin->tenant_id, 'name' => 'عميل', 'email' => 'c@example.com', 'status' => 'prospect']);

        // صرف بلا عميل، ثم رصيد غير كافٍ في الصف الثاني: لا شيء يُكتب
        $this->import('/inventory/warehouses/movements', [
            ['جبس', 'رئيسي', 'إدخال', 5], ['جبس', 'رئيسي', 'إخراج', 1],
        ])->assertSessionHasErrors('file');
        $this->import('/inventory/warehouses/movements', [
            ['جبس', 'رئيسي', 'إخراج', 8, 'عميل'], ['جبس', 'رئيسي', 'إخراج', 8, 'عميل'],
        ])->assertSessionHasErrors('file');
        $this->assertSame([10, 0], [(int) $item->refresh()->quantity, StockMovement::count()]);

        $this->import('/inventory/warehouses/movements', [['جبس', 'رئيسي', 'إخراج', 4, 'عميل']])->assertSessionHasNoErrors();
        $this->assertSame(6, (int) $item->refresh()->quantity);

        $this->import('/inventory/returns', [['عميل', 'جبس', 'م2', 'رجعت للمخزن', 9, 'رئيسي']])->assertSessionHasErrors('file');
        $this->import('/inventory/returns', [['عميل', 'جبس', 'م2', 'رجعت للمخزن', 3, 'رئيسي']])->assertSessionHasNoErrors();
        $this->assertSame(9, (int) $item->refresh()->quantity);
        $this->assertSame(1, ClientMaterialReturn::where('client_id', $client->id)->count());
    }
}
