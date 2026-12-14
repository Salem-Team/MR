<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\CrmOption;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** كل الأسماء والأرقام هنا وهمية. */
class ClientNotesAndImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function notes(Client $client): array
    {
        return $client->activities()->where('action', 'note')->reorder('id')->pluck('description')->all();
    }

    private function upload(array $sheets): array
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach ($sheets as $title => $cells) {
            $sheet = $book->createSheet()->setTitle($title);
            foreach ($cells as $anchor => $row) {
                $sheet->fromArray($row, null, $anchor);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        $this->post(route('clients.import'), ['file' => new UploadedFile($path, 'leads.xlsx', null, null, true)], $this->headers())
            ->assertSessionHasNoErrors();
        unlink($path);

        return session('import_result');
    }

    #[Test]
    public function notes_keep_history_including_repeats_and_legacy_values(): void
    {
        $admin = $this->user('admin');
        $employee = $this->user('employee');
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل تجريبي', 'status' => 'active']);
        // ملاحظة سابقة بلا سجل
        DB::table('clients')->where('id', $client->id)->update(['notes' => 'قديمة']);

        $this->actingAs($employee, 'web');
        $this->post(route('clients.notes.store', $client), ['note' => 'x'], $this->headers())->assertForbidden();

        $this->actingAs($admin, 'web');
        $this->post(route('clients.notes.store', $client), ['note' => 'جديدة'], $this->headers())->assertSessionHasNoErrors();
        $this->post(route('clients.notes.store', $client), ['note' => 'جديدة'], $this->headers())->assertSessionHasNoErrors();

        $this->assertSame('جديدة', $client->fresh()->notes);
        $this->assertSame(['قديمة', 'جديدة', 'جديدة'], $this->notes($client));

        $history = $this->get(route('clients.show', $client), $this->headers())->assertOk()->json('props.note_history');
        $this->assertSame(['جديدة', 'جديدة', 'قديمة'], array_column($history, 'note'));
        $this->assertSame($admin->name, $history[0]['user_name']);

        $this->assertSame(['من الإنشاء'], $this->notes(Client::create(['name' => 'آخر', 'status' => 'active', 'notes' => 'من الإنشاء'])));
    }

    #[Test]
    public function excel_import_reads_all_sheets_and_merges_duplicates(): void
    {
        $admin = $this->user('admin');
        Branch::query()->exists() || Branch::create(['name' => 'فرع تجريبي', 'tenant_id' => $admin->tenant_id]);
        $existing = Client::create([
            'tenant_id' => $admin->tenant_id, 'name' => 'عميل قائم', 'status' => 'active',
            'phone' => '01000000009', 'unit_type' => 'فيلا', 'notes' => 'ملاحظة أولى',
        ]);
        $this->actingAs($admin, 'web');

        $header = ['#', 'اسم العميل', 'رقم التليفون', 'نوع الوحده', 'مكان الوحده', 'حالة الوحده', 'مساحة الوحده', 'اسم المنصه', 'نتيجة المكالمه'];
        $file = [
            'ورقة1' => [
                'A1' => ['تاريخ اليوم24/  11/ 2026    (يوم  )الثلاثاء'],
                'A3' => $header,
                'A4' => [1, 'تجربة أ', 1000000001, 'شقه', 'حي تجريبي', 'محاره', '173+100', 'انستجرام', 'يطلب معاينة'],
                'A5' => [0, null, null, ' اليوم 2/12/2026  يوم(الاربعاء)'],
                'A6' => [2, 'تجربة ب', '971500000000...', '..', '.', '...', '120 صافي', 'منصة تجريبية', '.'],
                'A7' => [3, 'مكرر', '01000000009.', 'شقة', 'مكان جديد', null, null, 'مكالمه', 'ملاحظة ثانية'],
                'A8' => [4, null, 1000000004],
                'A9' => [5, 'رقم خاطئ', '12'],
            ],
            'ورقة2' => [
                'B2' => ['اسم العميل', 'رقم التليفون', 'حاله الوحده', 'الملاحظات'],
                'B3' => ['تجربة ج', 1000000003, 'متشطبة', null],
                'B4' => ['تجربة أ مكررة', 1000000001, 'رفع كفاءة', null],
            ],
        ];

        $result = $this->upload($file);

        $this->assertSame(3, $result['created']);
        $this->assertSame(2, $result['merged']);
        $this->assertSame(['ورقة1' => 5, 'ورقة2' => 2], $result['sheets']);
        $this->assertCount(2, $result['errors'], implode("\n", $result['errors']));
        $this->assertStringContainsString('ورقة «ورقة1» صف 8', $result['errors'][0]);

        $a = Client::where('phone', '01000000001')->sole();
        $this->assertSame(['شقه', 'حي تجريبي', 'محاره', '173+100', 'إنستغرام', 'يطلب معاينة'],
            [$a->unit_type, $a->unit_location, $a->unit_finishing, $a->unit_area, $a->source, $a->notes]);
        $this->assertSame('2026-11-24', $a->created_at->toDateString());
        $this->assertNotNull($a->branch_id);
        $this->assertNotNull($a->lead_status_id);
        $this->assertEquals($admin->tenant_id, $a->tenant_id);

        $b = Client::where('phone', '+971500000000')->sole();
        $this->assertSame([null, null, null, '120 صافي', 'منصة تجريبية', null],
            [$b->unit_type, $b->unit_location, $b->unit_finishing, $b->unit_area, $b->source, $b->notes]);
        $this->assertSame('2026-12-02', $b->created_at->toDateString());
        $this->assertContains('منصة تجريبية', CrmOption::names('lead_source'));

        $existing->refresh();
        $this->assertSame(['عميل قائم', 'فيلا', 'مكان جديد', 'مكالمة', 'ملاحظة ثانية'],
            [$existing->name, $existing->unit_type, $existing->unit_location, $existing->source, $existing->notes]);
        $this->assertSame(['ملاحظة أولى', 'ملاحظة ثانية'], $this->notes($existing));

        $listed = $this->get(route('clients.index'), $this->headers())->assertOk()->json('props.clients.data');
        $this->assertContains($a->id, array_column($listed, 'id'));

        // إعادة رفع الملف لا تكرر شيئًا
        $again = $this->upload($file);
        $this->assertSame(0, $again['created']);
        $this->assertSame(4, Client::count());
        $this->assertSame(['ملاحظة أولى', 'ملاحظة ثانية'], $this->notes($existing));
    }

    #[Test]
    public function downloaded_template_and_old_english_headers_still_import(): void
    {
        $this->actingAs($this->user('admin'), 'web');

        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $this->get(route('clients.import.template'))->assertOk()->getContent());
        $this->post(route('clients.import'), ['file' => new UploadedFile($path, 't.xlsx', null, null, true)], $this->headers())
            ->assertSessionHasNoErrors();
        unlink($path);
        $this->assertSame([1, []], [session('import_result')['created'], session('import_result')['errors']]);

        $result = $this->upload(['Sheet1' => [
            'A1' => ['name *', 'email', 'phone', 'company', 'status', 'notes'],
            'A2' => ['Fake Person', 'fake@example.com', '01000000005', 'Fake Co', 'inactive', 'hello'],
        ]]);
        $this->assertSame([1, []], [$result['created'], $result['errors']]);
        $this->assertSame('Fake Co', Client::where('email', 'fake@example.com')->sole()->company);
    }

    #[Test]
    public function arabic_csv_imports_and_edit_keeps_follow_up_offset(): void
    {
        config(['app.timezone' => 'Africa/Cairo']);
        $this->actingAs($this->user('admin'), 'web');

        $file = UploadedFile::fake()->createWithContent('leads.csv', "اسم العميل,رقم التليفون\nتجربة عربية,01000000007\n");
        $this->post(route('clients.import'), ['file' => $file], $this->headers())->assertSessionHasNoErrors();

        $client = Client::where('phone', '01000000007')->sole();
        $client->update(['follow_up_at' => '2026-12-13 20:00:00']);
        // XHR يمر على NormalizeSystemDateTimeResponse: يجب أن يبقى بساعة السيرفر
        $this->assertSame('2026/12/13 08:00 م', $this->get(route('clients.show', ['client' => $client, 'edit' => 1]), $this->headers())->json('props.edit_form.client.follow_up_at'));
    }
}
