<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use App\Services\Finance\ReportService;
use App\Support\AccountLog;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** دليل الحسابات بالملحق الفني: عام وفرعي، أرصدة لكل فرع، أستاذ مساعد، حذف مع استعادة، واستيراد. */
class ChartOfAccountsTreeTest extends FinanceAuditTestCase
{
    private const URL = '/finance/chart-of-accounts';

    private function account(string $code): ChartOfAccount
    {
        return ChartOfAccount::where('account_code', $code)->sole();
    }

    private function branch(string $name): int
    {
        return Branch::create(['tenant_id' => $this->tenant, 'name' => $name, 'code' => $name, 'is_active' => true])->id;
    }

    private function add(string $name, ?string $under, array $extra = []): ChartOfAccount
    {
        $this->post(self::URL, $extra + ['account_name' => $name, 'parent_account_id' => $under ? $this->account($under)->id : null])->assertSessionHasNoErrors();

        return ChartOfAccount::where('account_name', $name)->sole();
    }

    private function entry(array $lines, bool $post = true)
    {
        $response = $this->post('/finance/journal-entries', ['entry_date' => now()->toDateString(), 'description' => 'قيد', 'narration' => null, 'lines' => $lines]);
        if ($post) {
            $response->assertSessionHasNoErrors();
            JournalEntry::latest('id')->first()->post($this->admin->id);
        }

        return $response;
    }

    public function test_child_takes_its_code_and_type_from_the_general_account(): void
    {
        $this->assertSame(['1110', 'assets', 2], array_values($this->add('خزينة أ', '1100')->only(['account_code', 'account_type', 'level'])));
        $this->assertSame('1120', $this->add('خزينة ب', '1100')->account_code);
        $this->assertSame('1111', $this->add('خزينة أ-1', '1110')->account_code);
        $this->assertSame('11111', $this->add('خزينة أ-1-1', '1111')->account_code);

        $this->account('1120')->delete();
        $this->assertSame('1130', $this->add('خزينة ج', '1100')->account_code, 'كود المحذوف محجوز حتى يُستعاد');
        // 1500 أول متاح؛ 1590 وأكواد القيود التلقائية لا تُقترح
        $this->assertSame('1500', $this->add('أصل رئيسي', null, ['account_type' => 'assets'])->account_code);
        $this->get(self::URL.'?under='.$this->account('1100')->id)->assertInertia(fn (Assert $p) => $p->where('suggestedCode', '1140'));

        $this->post(self::URL, ['account_name' => 'خطأ', 'account_type' => 'expenses', 'parent_account_id' => $this->account('1100')->id])->assertSessionHasErrors('parent_account_id');
        $this->put(self::URL.'/'.$this->account('1100')->id, ['account_code' => '1100', 'account_name' => 'النقدية', 'account_type' => 'expenses'])->assertSessionHasErrors('account_type');
    }

    public function test_general_account_is_not_chosen_in_a_manual_entry_until_it_already_has_movements(): void
    {
        $child = $this->add('مصروف كهرباء', '5200');
        $parent = $this->account('5200');
        $lines = fn (int $id) => [['account_id' => $id, 'debit_amount' => 10], ['account_id' => $this->account('1100')->id, 'credit_amount' => 10]];
        $offered = fn () => collect($this->get('/finance/journal-entries/create')->viewData('page')['props']['accounts'])->pluck('id');

        $this->assertFalse($offered()->contains($parent->id));
        $this->entry($lines($parent->id), false)->assertSessionHasErrors('lines.0.account_id');
        $this->entry($lines($child->id));
        $expenses = collect($this->get('/finance/expenses/create')->viewData('page')['props']['accounts'])->pluck('id');
        $this->assertSame([false, true], [$expenses->contains($parent->id), $expenses->contains($child->id)]);

        // عليه حركة من قبل أن يصبح عاماً: يُتاح لتصحيحها أو نقلها
        $this->add('نقدية فرعية', '1100');
        $this->assertTrue($offered()->contains($this->account('1100')->id));
    }

    public function test_balances_follow_the_branch_and_general_ledger_includes_children(): void
    {
        [$a, $b] = [$this->branch('القاهرة'), $this->branch('الجيزة')];
        $boxA = $this->add('خزينة القاهرة', '1100', ['branch_id' => $a, 'opening_balance' => 500]);
        $boxB = $this->add('خزينة الجيزة', '1100', ['branch_id' => $b]);
        $sales = $this->account('4100')->id;
        $this->entry([['account_id' => $boxA->id, 'debit_amount' => 1000], ['account_id' => $sales, 'credit_amount' => 1000]]);
        $this->entry([['account_id' => $boxB->id, 'debit_amount' => 300], ['account_id' => $sales, 'credit_amount' => 300]]);

        $balance = fn (int $branch, ChartOfAccount $x) => (float) collect($this->get(self::URL."?branch_id={$branch}")->viewData('page')['props']['accounts'])->firstWhere('id', $x->id)['balance'];
        $this->assertSame([1500.0, 300.0], [$balance(0, $boxA), $balance(0, $boxB)]);
        $this->assertSame([1500.0, 0.0], [$balance($a, $boxA), $balance($a, $boxB)]);
        $this->assertSame([0.0, 300.0], [$balance($b, $boxA), $balance($b, $boxB)]);

        $ledger = app(ReportService::class)->getGeneralLedger($this->account('1100')->id);
        $this->assertSame(1800.0, (float) $ledger['closing_balance']);
    }

    public function test_panel_splits_the_receivable_by_client(): void
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل أ', 'email' => 'a@x.test', 'phone' => '010']);
        [$receivable, $sales] = [$this->account('1200')->id, $this->account('4100')->id];
        $this->entry([['account_id' => $receivable, 'debit_amount' => 700, 'client_id' => $client->id], ['account_id' => $sales, 'credit_amount' => 700]]);
        $this->entry([['account_id' => $receivable, 'debit_amount' => 50], ['account_id' => $sales, 'credit_amount' => 50]]);

        $this->get(self::URL."?account={$receivable}")->assertInertia(fn (Assert $p) => $p
            ->where('detail.debit', fn ($v) => (float) $v === 750.0)
            ->where('detail.subledger.title', 'الأستاذ المساعد')
            ->where('detail.subledger.rows', fn ($rows) => collect($rows)->map(fn ($r) => [$r['name'], (float) $r['amount']])->all() === [['عميل أ', 700.0], ['رصيد افتتاحي أو غير محدد', 50.0]]));
    }

    public function test_delete_goes_to_trash_and_is_refused_when_the_account_is_in_use(): void
    {
        $free = $this->add('مصروف مؤقت', '5200');
        foreach (['5200', '1100', '2100'] as $code) { // عام، وأساسيان للقيود التلقائية
            $this->delete(self::URL.'/'.$this->account($code)->id)->assertSessionHas('error');
        }
        $opening = $this->add('مصروف بافتتاحي', '5200', ['opening_balance' => 5]);
        $this->delete(self::URL."/{$opening->id}")->assertSessionHas('error');

        $this->delete(self::URL."/{$free->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($free);
        $this->get(self::URL)->assertInertia(fn (Assert $p) => $p->where('trashCount', 1)->where('accounts', fn ($rows) => ! collect($rows)->contains('id', $free->id)));
        $this->post(self::URL, ['account_name' => 'تحت محذوف', 'account_type' => 'expenses', 'parent_account_id' => $free->id])->assertSessionHasErrors('parent_account_id');
        $this->entry([['account_id' => $free->id, 'debit_amount' => 1], ['account_id' => $this->account('1100')->id, 'credit_amount' => 1]], false)->assertSessionHasErrors('lines.0.account_id');

        $this->get('/system/trash?type=accounts')->assertInertia(fn (Assert $p) => $p->where('rows.data.0.name', 'مصروف مؤقت'));
        $this->post("/system/trash/accounts/{$free->id}/restore")->assertSessionHas('success');
        $this->assertNotSoftDeleted($free);
    }

    public function test_excel_import_saves_the_whole_file_or_nothing(): void
    {
        $this->branch('القاهرة');
        $header = 'رقم الحساب,اسم الحساب *,رقم الحساب العام,النوع,الرصيد الافتتاحي,الفرع,مركز التكلفة';
        $upload = fn (string ...$rows) => $this->post(self::URL.'/import', ['confirm' => 1, 'file' => UploadedFile::fake()->createWithContent('coa.csv', "\u{FEFF}".implode("\n", [$header, ...$rows]))]);

        $upload('1150,بنك مصر,1100,,2500,القاهرة,', ',فرع بنك مصر,1150,,,,', '7000,غلط,9999,,,,')->assertSessionHasErrors('file');
        $this->assertFalse(ChartOfAccount::where('account_code', '1150')->exists());

        $upload('1150,بنك مصر,1100,,2500,القاهرة,', ',فرع بنك مصر,1150,,,,', '5700,مصروف جديد,,المصروفات,,,إلزامي')->assertSessionHasNoErrors();
        $bank = $this->account('1150');
        $this->assertSame([$this->account('1100')->id, 2500.0, 2500.0], [$bank->parent_account_id, (float) $bank->opening_balance, (float) $bank->current_balance]);
        $this->assertSame('1151', ChartOfAccount::where('account_name', 'فرع بنك مصر')->sole()->account_code);
        $this->assertSame('required', $this->account('5700')->cost_center_policy);
        $this->get(self::URL.'/import/template')->assertOk();
    }

    public function test_exported_file_comes_back_unchanged_and_edits_are_previewed_before_saving(): void
    {
        $this->branch('القاهرة');
        $box = $this->add('=خزينة, "أ"', '1100', ['account_code' => '0110', 'opening_balance' => 12.35, 'branch_id' => Branch::where('name', 'القاهرة')->value('id'), 'activity_type' => 'other', 'activity_type_other' => 'خيري']);
        $this->post(self::URL."/{$box->id}/analyses", ['name' => 'السباكة'])->assertSessionHasNoErrors();
        $this->post(self::URL."/{$box->id}/analyses", ['name' => 'تركيب', 'parent_id' => AccountAnalysis::sole()->id])->assertSessionHasNoErrors();
        $before = ChartOfAccount::orderBy('id')->get()->toArray();

        $file = $this->get(self::URL.'/export?format=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        $send = fn (string $path, bool $confirm) => $this->post(self::URL.'/import', ['confirm' => $confirm, 'file' => new UploadedFile($path, 'coa.xlsx', null, null, true)]);
        $copy = tempnam(sys_get_temp_dir(), 'coa').'.xlsx';
        copy($file, $copy);

        $send($copy, false)->assertSessionHasNoErrors()->assertSessionHas('accounts_import', fn ($r) => [$r['added'], $r['updated'], $r['same'], $r['analyses']] === [0, 0, count($before), 0]);
        $send($copy, true)->assertSessionHasNoErrors();
        $this->assertSame($before, ChartOfAccount::orderBy('id')->get()->toArray(), 'رفع الملف المصدّر كما هو لا يغيّر شيئاً');

        $book = IOFactory::load($copy);
        $sheet = $book->getSheet(0);
        foreach ($sheet->getRowIterator(2) as $row) {
            if ($sheet->getCell("A{$row->getRowIndex()}")->getValue() === '0110') {
                $sheet->setCellValue("B{$row->getRowIndex()}", 'خزينة المعرض')->setCellValue("E{$row->getRowIndex()}", 20);
            }
        }
        (new Xlsx($book))->save($copy);
        $logs = AccountLog::query()->count();
        $send($copy, false)->assertSessionHas('accounts_import', fn ($r) => $r['updated'] === 1 && $r['rows'][0]['changes'] === [
            ['label' => 'اسم الحساب', 'old' => '=خزينة, "أ"', 'new' => 'خزينة المعرض'], ['label' => 'الرصيد الافتتاحي', 'old' => '12.35', 'new' => '20.00'],
        ]);
        $this->assertSame(['=خزينة, "أ"', $logs], [$box->fresh()->account_name, AccountLog::query()->count()], 'المعاينة لا تحفظ ولا تُسجَّل');
        $send($copy, true)->assertSessionHasNoErrors();
        $this->assertSame(['خزينة المعرض', 20.0, 20.0], [$box->fresh()->account_name, (float) $box->fresh()->opening_balance, (float) $box->fresh()->current_balance]);
        $this->get(self::URL.'/export?format=pdf')->assertOk();
    }

    public function test_import_refuses_repeated_trashed_and_unsafe_rows(): void
    {
        $gone = $this->add('محذوف', '1100');
        $gone->delete();
        $child = $this->add('خزينة أ', '1100');
        $upload = fn (string ...$rows) => $this->post(self::URL.'/import', ['confirm' => 1, 'file' => UploadedFile::fake()->createWithContent('coa.csv', "\u{FEFF}".implode("\n", ['رقم الحساب,اسم الحساب *,رقم الحساب العام,النوع', ...$rows]))]);
        $count = ChartOfAccount::count();

        $upload("{$gone->account_code},جديد,1100,")->assertSessionHasErrors('file');
        $upload("{$child->account_code},أ,,", "{$child->account_code},ب,,")->assertSessionHasErrors('file');
        $upload("1100,النقدية,{$child->account_code},")->assertSessionHasErrors('file'); // تحت حساب متفرع منه
        $upload('1100,النقدية,,المصروفات')->assertSessionHasErrors('file');
        $this->assertSame([$count, 'خزينة أ'], [ChartOfAccount::count(), $child->fresh()->account_name]);

        $upload(',خزينة أ,1100,')->assertSessionHasNoErrors(); // بلا رقم ونفس الاسم: نفس الحساب
        $this->assertSame($count, ChartOfAccount::count());
    }

    public function test_analyses_add_up_to_the_balance_and_can_be_moved(): void
    {
        $expense = $this->add('مصروف موقع', '5200');
        $url = self::URL."/{$expense->id}/analyses";
        $add = function (string $name, ?int $parent = null) use ($url) {
            $this->post($url, ['name' => $name, 'parent_id' => $parent])->assertSessionHasNoErrors();

            return AccountAnalysis::latest('id')->first();
        };
        [$a, $b] = [$add('السباكة'), $add('الكهرباء')];
        $special = $add('تركيب', $a->id);
        $line = fn (float $amount, ?int $analysis) => $this->entry([['account_id' => $expense->id, 'debit_amount' => $amount, 'analysis_id' => $analysis], ['account_id' => $this->account('1100')->id, 'credit_amount' => $amount]]);
        $line(100.10, $special->id);
        $line(50, $a->id);
        $line(7, null);

        $detail = $this->get(self::URL."?account={$expense->id}")->viewData('page')['props']['detail'];
        $this->assertEquals([$a->id => 50, $b->id => 0, $special->id => 100.10], collect($detail['analyses'])->pluck('amount', 'id')->all());
        $this->assertEquals(157.10, $detail['debit']);

        $this->post($url, ['name' => ' السباكة '])->assertSessionHasErrors('name');
        $this->patch("{$url}/{$a->id}", ['name' => 'السباكة', 'parent_id' => $b->id])->assertSessionHasErrors('name');
        $this->patch("{$url}/{$special->id}", ['name' => 'تركيب', 'parent_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $special->fresh()->parent_id);
        $this->patch(self::URL.'/'.$this->account('5200')->id."/analyses/{$special->id}", ['name' => 'x'])->assertNotFound();
    }

    public function test_log_keeps_every_change_with_the_value_before_and_after(): void
    {
        $box = $this->add('خزينة', '1100');
        $this->patch(self::URL."/{$box->id}/parent", ['parent_account_id' => null])->assertSessionHasNoErrors();
        $this->entry([['account_id' => $box->id, 'debit_amount' => 5], ['account_id' => $this->account('4100')->id, 'credit_amount' => 5]]);

        $logs = $this->get(self::URL."/log?account={$box->id}")->assertOk()->viewData('page')['props']['logs']['data'];
        $this->assertSame(['updated', 'created'], array_column($logs, 'action'), 'حركة الرصيد من القيود ليست تعديلاً');
        $this->assertSame([['label' => 'يتبع', 'old' => $this->account('1100')->account_code.' '.$this->account('1100')->account_name, 'new' => '']], $logs[0]['changes']);
        $this->assertSame($this->admin->name, $logs[0]['user']);
        $this->assertStringContainsString('نقل بالسحب', $logs[0]['note']);
        $this->assertCount(1, $this->get(self::URL."/log?account={$box->id}&action=created")->viewData('page')['props']['logs']['data']);
        $this->get(self::URL.'/log?format=xlsx')->assertOk()->assertDownload();
        $this->get(self::URL.'/log?action=x')->assertSessionHasErrors('action');
    }

    public function test_locked_accountant_cannot_add_an_account_to_another_branch(): void
    {
        [$a, $b] = [$this->branch('القاهرة'), $this->branch('الجيزة')];
        $user = $this->accountant();
        $user->roles()->first()->permissions()->detach(\App\Models\Permission::where('slug', 'finance.branches.view_all')->pluck('id'));
        $user->forceFill(['branch_id' => $a])->save();
        $user->clearPermissionSlugsCache();
        $this->actingAs($user->fresh(), 'web');

        $data = ['account_name' => 'خزينة', 'parent_account_id' => $this->account('1100')->id];
        $this->post(self::URL, $data + ['branch_id' => $b])->assertSessionHasErrors('branch_id');
        $this->post(self::URL, $data + ['branch_id' => $a])->assertSessionHasNoErrors();
    }
}
