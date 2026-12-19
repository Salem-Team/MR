<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientMaterial;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TechnicalOfficeExcelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(?User $holder, string $name = 'عميل'): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => $name, 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'materials', 'user_id' => $holder?->id, 'assigned_at' => now()]);

        return $c;
    }

    private function stock(string $name, int $qty, string $unit = 'م2'): void
    {
        $w = \App\Models\Warehouse::firstOrCreate(['tenant_id' => Tenant::query()->value('id'), 'code' => 'T1'], ['name' => 'مخزن', 'is_active' => true]);
        \App\Models\InventoryItem::create(['warehouse_id' => $w->id, 'name' => $name, 'unit' => $unit, 'quantity' => $qty]);
    }

    private function material(Client $c, array $a = []): ClientMaterial
    {
        return ClientMaterial::create($a + ['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0]);
    }

    /** يقرأ ملف xlsx من استجابة التحميل. */
    private function sheet($response): array
    {
        $response->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        file_put_contents($path, $response->baseResponse->getFile()->getContent());

        return \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
    }

    private function upload(array $rows): UploadedFile
    {
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $ss->getActiveSheet()->fromArray(array_merge([['العميل', 'الخامة', 'الوحدة', 'المطلوب', 'المتاح']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'im').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save($path);

        return new UploadedFile($path, 'in.xlsx', null, null, true);
    }

    #[Test]
    public function shortages_export_has_headers_rows_scoped_and_no_money(): void
    {
        $me = $this->user('technical_office');
        $mine = $this->client($me, 'عميلي');
        $this->material($mine);
        $this->material($mine, ['name' => 'متوفر', 'availability' => 'available', 'available_qty' => 75]);
        $this->material($this->client($this->user('technical_office'), 'عميل غيري'));

        $rows = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/shortages/export'));
        $this->assertSame(['العميل', 'الخامة', 'الوحدة', 'المطلوب', 'المتاح', 'الناقص', 'أمر التوريد', 'الحالة'], $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame(['عميلي', 'جبس', 'م2'], array_slice($rows[1], 0, 3));
        $this->assertEquals(75, $rows[1][5]);
        $this->assertStringNotContainsString('سعر', implode('|', $rows[0]));
    }

    #[Test]
    public function orders_requests_and_review_export(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $m = $this->material($c);
        $o = SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'status' => 'requested', 'number' => 'SO-2026-001', 'requested_by' => $me->id, 'requested_at' => now()]);
        $m->update(['supply_order_id' => $o->id]);
        $this->client($this->user('technical_office'), 'غيري');

        $orders = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/supply-orders/export'));
        $this->assertSame(['رقم الأمر', 'العميل', 'عدد الخامات', 'تاريخ الطلب', 'الحالة'], $orders[0]);
        $this->assertCount(2, $orders);
        $this->assertSame('SO-2026-001', $orders[1][0]);

        $reqs = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/export'));
        $this->assertCount(2, $reqs);
        $this->assertSame('عميلي', $reqs[1][0]);

        $rev = $this->sheet($this->actingAs($me, 'web')->get("/technical-office/{$c->id}/export"));
        $this->assertSame('جبس', $rev[1][1]);
    }

    #[Test]
    public function review_export_forbidden_for_other_holder_and_unauthorised_role(): void
    {
        $c = $this->client($this->user('technical_office'));
        $this->actingAs($this->user('technical_office'), 'web')->getJson("/technical-office/{$c->id}/export")->assertForbidden();
        $this->actingAs($this->user('sales'), 'web')->getJson('/technical-office/shortages/export')->assertForbidden();
        $this->actingAs($this->user('sales'), 'web')->postJson('/technical-office/shortages/import', ['file' => $this->upload([])])->assertForbidden();
    }

    #[Test]
    public function import_creates_materials_with_derived_availability(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $this->stock('جبس', 40);

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => $this->upload([
            ['عميلي', 'جبس', 'م2', 100, 40], [$c->id, 'سيراميك', 'م2', 10, 0],
        ])])->assertSessionHasNoErrors();

        $a = ClientMaterial::where('client_id', $c->id)->where('name', 'جبس')->first();
        $this->assertSame('partial', $a->availability);
        $this->assertEquals(40, $a->available_qty);
        $this->assertSame('unavailable', ClientMaterial::where('name', 'سيراميك')->value('availability'));
    }

    #[Test]
    public function arabic_csv_is_accepted_and_text_files_are_rejected(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $body = "العميل,الخامة,الوحدة,المطلوب,المتاح\nعميلي,جبس,م2,100,40\n";

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', $body)])->assertSessionHasNoErrors();
        $this->assertSame(1, ClientMaterial::where('client_id', $c->id)->count());

        $this->post('/technical-office/shortages/import', ['file' => UploadedFile::fake()->createWithContent('a.txt', $body)])->assertSessionHasErrors('file');
    }

    #[Test]
    public function import_with_bad_row_imports_nothing_and_reports_row(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $other = $this->client($this->user('technical_office'), 'غيري');
        $m = $this->material($c, ['name' => 'مطلوب', 'supply_order_id' => SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'status' => 'requested', 'number' => 'SO-1', 'requested_by' => $me->id, 'requested_at' => now()])->id]);

        $res = $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => $this->upload([
            ['عميلي', 'جبس', 'م2', 100, 40], ['غيري', 'x', 'م2', 5, 0], ['عميلي', 'مطلوب', 'م2', 75, 0],
        ])]);

        $err = session('errors')->first('file');
        $this->assertStringContainsString('الصف 3', $err);
        $this->assertStringContainsString('الصف 4', $err);
        $this->assertSame(1, ClientMaterial::withoutGlobalScopes()->count());
        $this->assertSame(0, ClientMaterial::withoutGlobalScopes()->where("client_id", $other->id)->count());
    }

    private function foreignClient(): Client
    {
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $c = Client::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'name' => 'غريب', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'client_id' => $c->id, 'stage' => 'materials', 'user_id' => null, 'assigned_at' => now()]);

        return $c;
    }

    #[Test]
    public function study_requests_import_happy_path_and_template(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $this->stock('جبس', 40);

        $this->actingAs($me, 'web')->post('/technical-office/import', ['file' => $this->upload([
            ['عميلي', 'جبس', 'م2', 100, 'متوفر جزئياً', 40], [$c->id, 'سيراميك', 'م2', 10, 'غير متوفر', null],
        ])])->assertSessionHasNoErrors();

        $this->assertSame('partial', ClientMaterial::where('name', 'جبس')->value('availability'));
        $this->assertEquals(40, ClientMaterial::where('name', 'جبس')->value('available_qty'));
        $this->assertSame('unavailable', ClientMaterial::where('name', 'سيراميك')->value('availability'));

        $t = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/template'));
        $this->assertSame(['العميل', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], $t[0]);
    }

    #[Test]
    public function study_requests_import_rejects_foreign_client_and_client_with_materials_and_bad_rows(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $has = $this->client($me, 'عنده خامات');
        $this->material($has);
        $foreign = $this->foreignClient();

        $this->actingAs($me, 'web')->post('/technical-office/import', ['file' => $this->upload([
            ['عميلي', 'جبس', 'م2', 100, 'متوفر', null], [$foreign->id, 'x', 'م2', 5, 'متوفر', null],
            ['عنده خامات', 'y', 'م2', 5, 'متوفر', null], ['عميلي', 'z', 'م2', -1, 'متوفر', null], ['عميلي', 'w', 'م2', 'غلط', null, null],
        ])]);

        $err = session('errors')->first('file');
        foreach ([3, 4, 5, 6] as $line) {
            $this->assertStringContainsString("الصف {$line}", $err);
        }
        $this->assertStringNotContainsString('الصف 2', $err);
        $this->assertSame(0, ClientMaterial::where('client_id', $c->id)->count());
        $this->assertSame(0, ClientMaterial::withoutGlobalScopes()->where('client_id', $foreign->id)->count());
    }

    #[Test]
    public function supply_orders_import_groups_rows_per_client_and_numbers_orders(): void
    {
        $me = $this->user('technical_office');
        $a = $this->client($me, 'أ');
        $b = $this->client($me, 'ب');
        $m1 = $this->material($a);
        $m2 = $this->material($a, ['name' => 'سيراميك']);
        $m3 = $this->material($b);

        $this->actingAs($me, 'web')->post('/technical-office/supply-orders/import', ['file' => $this->upload([
            ['أ', $m1->id, null], ['أ', 'سيراميك', 'م2'], [$b->id, $m3->id, null],
        ])])->assertSessionHasNoErrors();

        $this->assertSame(2, SupplyOrder::count());
        $this->assertSame($m1->fresh()->supply_order_id, $m2->fresh()->supply_order_id);
        $this->assertNotSame($m1->fresh()->supply_order_id, $m3->fresh()->supply_order_id);
        $this->assertEqualsCanonicalizing(['SO-'.now()->year.'-001', 'SO-'.now()->year.'-002'], SupplyOrder::pluck('number')->all());

        $t = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/supply-orders/template'));
        $this->assertSame('العميل (اسم أو رقم)', $t[0][0]);
    }

    #[Test]
    public function supply_orders_import_rejects_foreign_ordered_and_other_clients_materials(): void
    {
        $me = $this->user('technical_office');
        $a = $this->client($me, 'أ');
        $b = $this->client($me, 'ب');
        $ok = $this->material($a);
        $ordered = $this->material($a, ['name' => 'مطلوب', 'supply_order_id' => SupplyOrder::create(['tenant_id' => $a->tenant_id, 'client_id' => $a->id, 'status' => 'requested', 'number' => 'SO-1', 'requested_by' => $me->id, 'requested_at' => now()])->id]);
        $bm = $this->material($b);
        $foreign = $this->foreignClient();

        $this->actingAs($me, 'web')->post('/technical-office/supply-orders/import', ['file' => $this->upload([
            ['أ', $ok->id, null], [$foreign->id, 1, null], ['أ', $bm->id, null], ['ب', 'غير موجودة', null], ['أ', $ordered->id, null],
        ])]);

        $err = session('errors')->first('file');
        foreach ([3, 4, 5, 6] as $line) {
            $this->assertStringContainsString("الصف {$line}", $err);
        }
        $this->assertStringNotContainsString('الصف 2', $err);
        $this->assertSame(1, SupplyOrder::withoutGlobalScopes()->count());
        $this->assertNull($ok->fresh()->supply_order_id);
    }

    #[Test]
    public function export_scopes_all_open_clients_and_neutralizes_formula_cells(): void
    {
        $me = $this->user('technical_office');
        for ($i = 0; $i < 200; $i++) {
            $this->client($me, "bulk{$i}");
        }
        $beyond = $this->client($me, 'العميل-٢٠١');
        $this->material($beyond, ['name' => '=1+1']);

        $rows = $this->sheet($this->actingAs($me, 'web')->get('/technical-office/shortages/export'));
        $this->assertContains('العميل-٢٠١', array_column(array_slice($rows, 1), 0));
        $formulaRow = collect(array_slice($rows, 1))->first(fn ($r) => ($r[0] ?? null) === 'العميل-٢٠١');
        $this->assertSame("'=1+1", $formulaRow[1]);
    }

    #[Test]
    public function review_import_creates_and_updates_materials_and_enforces_guard(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me, 'عميلي');
        $this->material($c, ['name' => 'جبس', 'quantity' => 10]);
        $this->stock('دهان', 5, 'لتر');

        $this->actingAs($me, 'web')->post("/technical-office/{$c->id}/import", ['file' => $this->upload([
            [1, 'جبس', 'م2', 100, 40, 60, 'متوفر جزئياً'], [2, 'دهان', 'لتر', 5, 5, 0, 'متوفر'],
        ])])->assertSessionHasNoErrors();

        $this->assertSame(2, ClientMaterial::where('client_id', $c->id)->count());
        $this->assertEquals(100, ClientMaterial::where('name', 'جبس')->value('quantity'));
        $this->assertSame('available', ClientMaterial::where('name', 'دهان')->value('availability'));

        $this->actingAs($me, 'web')->post("/technical-office/{$c->id}/import", ['file' => $this->upload([
            [1, 'ok', 'م2', 1, 1, 0, 'متوفر'], [2, 'bad', 'م2', -5],
        ])]);
        $this->assertStringContainsString('الصف 3', session('errors')->first('file'));
        $this->assertSame(0, ClientMaterial::where('name', 'ok')->count());

        $this->actingAs($this->user('technical_office'), 'web')->postJson("/technical-office/{$c->id}/import", ['file' => $this->upload([])])->assertForbidden();
        $foreign = $this->foreignClient();
        $this->actingAs($me, 'web')->postJson("/technical-office/{$foreign->id}/import", ['file' => $this->upload([])])->assertNotFound();

        $t = $this->sheet($this->actingAs($me, 'web')->get("/technical-office/{$c->id}/template"));
        $this->assertSame(['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], $t[0]);
    }

    #[Test]
    public function new_imports_and_templates_forbidden_without_permission(): void
    {
        $sales = $this->user('sales');
        $c = $this->client($this->user('technical_office'));
        foreach (['/technical-office/import', '/technical-office/supply-orders/import', "/technical-office/{$c->id}/import"] as $url) {
            $this->actingAs($sales, 'web')->postJson($url, ['file' => $this->upload([])])->assertStatus(str_contains($url, (string) $c->id) ? 404 : 403); // العميل بعد الحجز مخفي عن السيلز
        }
        foreach (['/technical-office/template', '/technical-office/supply-orders/template', "/technical-office/{$c->id}/template"] as $url) {
            $this->actingAs($sales, 'web')->getJson($url)->assertStatus(str_contains($url, (string) $c->id) ? 404 : 403);
        }
    }

    #[Test]
    public function import_rejects_corrupt_workbook_with_validation_error_not_500(): void
    {
        $me = $this->user('technical_office');
        $path = tempnam(sys_get_temp_dir(), 'bad').'.xlsx';
        file_put_contents($path, 'not a real workbook');

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => new UploadedFile($path, 'bad.xlsx', null, null, true)])
            ->assertSessionHasErrors('file');
    }

    #[Test]
    public function import_caps_rows_at_500(): void
    {
        $me = $this->user('technical_office');
        $rows = array_fill(0, 501, ['x', 'جبس', 'م2', 1, 0]);

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => $this->upload($rows)])
            ->assertSessionHasErrors('file');
        $this->assertStringContainsString('500', session('errors')->first('file'));
    }

    #[Test]
    public function import_error_message_lists_first_20_and_counts_rest(): void
    {
        $me = $this->user('technical_office');
        $rows = array_fill(0, 30, ['لا أحد', 'جبس', 'م2', 1, 0]);

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => $this->upload($rows)])
            ->assertSessionHasErrors('file');
        $msg = session('errors')->first('file');
        $this->assertCount(21, preg_split('/\R/u', $msg));
        $this->assertStringContainsString('و 10 أخطاء أخرى', $msg);
    }
}
