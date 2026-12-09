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

        $this->actingAs($me, 'web')->post('/technical-office/shortages/import', ['file' => $this->upload([
            ['عميلي', 'جبس', 'م2', 100, 40], [$c->id, 'سيراميك', 'م2', 10, 0],
        ])])->assertSessionHasNoErrors();

        $a = ClientMaterial::where('client_id', $c->id)->where('name', 'جبس')->first();
        $this->assertSame('partial', $a->availability);
        $this->assertEquals(40, $a->available_qty);
        $this->assertSame('unavailable', ClientMaterial::where('name', 'سيراميك')->value('availability'));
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
}
