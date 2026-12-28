<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Liability;
use App\Models\Finance\Payment;
use App\Models\Finance\Voucher;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Finance\ReportService;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

/** الفروع في الحسابات: كل قيد بفرعه، ومجموع الفروع = المجمع، والمقصور على فرع لا يرى غيره. */
class FinanceBranchTest extends FinanceAuditTestCase
{
    /** @var array<int, array{branch: Branch, client: Client, project: Project, cash: BankAccount}> */
    private array $b = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1 => 'القاهرة', 2 => 'الإسكندرية'] as $n => $name) {
            $branch = Branch::create(['tenant_id' => $this->tenant, 'name' => $name, 'code' => "B$n", 'is_active' => true]);
            $client = Client::create(['tenant_id' => $this->tenant, 'name' => "عميل $n", 'status' => 'active', 'branch_id' => $branch->id]);
            $account = ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => "110$n", 'account_name' => "خزينة $n", 'account_type' => 'assets', 'normal_balance' => 'Debit', 'is_active' => true]);
            $this->b[$n] = [
                'branch' => $branch, 'client' => $client,
                'project' => Project::create(['tenant_id' => $this->tenant, 'name' => "مشروع $n", 'code' => "PB-$n", 'start_date' => now(), 'client_id' => $client->id, 'branch_id' => $branch->id]),
                'cash' => BankAccount::create(['tenant_id' => $this->tenant, 'kind' => 'cash', 'account_name' => "خزينة $n", 'bank_name' => 'خزينة', 'account_number' => "C$n", 'opening_date' => now(), 'currency' => 'EGP', 'status' => 'active', 'branch_id' => $branch->id, 'account_id' => $account->id]),
            ];
        }
    }

    private function id(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id');
    }

    /** قيد يدوي مرحّل: مدين/دائن بكود الحساب، بفرع أو مركز تكلفة. */
    private function entry(string $debit, string $credit, float $amount, ?int $branchId = null, ?int $center = null): JournalEntry
    {
        $this->post(route('finance.journal-entries.store'), [
            'entry_date' => now()->toDateString(), 'description' => 'قيد', 'branch_id' => $branchId,
            'lines' => [
                ['account_id' => $this->id($debit), 'debit_amount' => $amount, 'credit_amount' => 0, 'cost_center_id' => $center],
                ['account_id' => $this->id($credit), 'debit_amount' => 0, 'credit_amount' => $amount, 'cost_center_id' => $center],
            ],
        ])->assertSessionHasNoErrors();
        $entry = JournalEntry::latest('id')->first();
        if ($entry->status !== 'posted') {
            $this->post(route('finance.journal-entries.post', $entry))->assertSessionHasNoErrors();
        }

        return $entry->fresh('lines');
    }

    private function branch(int $n): int
    {
        return $this->b[$n]['branch']->id;
    }

    private function branchAccountant(int $n): User
    {
        $user = $this->accountant();
        $user->update(['branch_id' => $this->branch($n)]);
        $user->roles()->first()->permissions()->detach(Permission::where('slug', 'finance.branches.view_all')->value('id'));
        $user->clearPermissionSlugsCache();

        return $user->fresh();
    }

    #[Test]
    public function entries_take_their_branch_and_reversal_keeps_it(): void
    {
        $manual = $this->entry('1100', '4100', 100, $this->branch(1));
        $this->assertSame([$this->branch(1)], $manual->lines->pluck('branch_id')->unique()->values()->all());

        $center = CostCenter::idForProject($this->b[2]['project']->id);
        $byCenter = $this->entry('5100', '1100', 50, null, $center);
        $this->assertSame($this->branch(2), $byCenter->branch_id);

        // سطر الخزينة بفرعها حتى لو القيد لفرع آخر
        $mixed = $this->entry('1102', '4100', 30, $this->branch(1));
        $this->assertSame([$this->branch(2), $this->branch(1)], $mixed->lines->sortBy('line_order')->pluck('branch_id')->all());

        $this->post(route('finance.journal-entries.reverse', $mixed), ['reason' => 'خطأ'])->assertSessionHasNoErrors();
        $reversal = JournalEntry::latest('id')->with('lines')->first();
        $this->assertSame($this->branch(1), $reversal->branch_id);
        $this->assertSame(0.0, (float) JournalEntryLine::where('branch_id', $this->branch(2))->where('account_id', $this->id('1102'))->selectRaw('SUM(debit_amount - credit_amount) as n')->value('n'));
    }

    #[Test]
    public function branch_reports_add_up_to_the_consolidated_one(): void
    {
        $this->entry('1101', '4100', 1000, $this->branch(1));
        $this->entry('5100', '1101', 300, $this->branch(1));
        $this->entry('1102', '4100', 500, $this->branch(2));
        $this->entry('5100', '1102', 700, $this->branch(2));
        $this->entry('1100', '4100', 40);
        $this->post(route('finance.treasury.transfers.store'), [
            'from_bank_account_id' => $this->b[1]['cash']->id, 'to_bank_account_id' => $this->b[2]['cash']->id, 'amount' => 200, 'transfer_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        [$start, $end] = [now()->startOfMonth(), now()->endOfMonth()];
        ['rows' => $rows, 'total' => $total] = app(ReportService::class)->getBranchPerformance($start, $end);
        $rows = collect($rows)->keyBy('name');
        $this->assertEquals([1000, 300, 700, 500], [$rows['القاهرة']['revenue'], $rows['القاهرة']['expenses'], $rows['القاهرة']['net'], $rows['القاهرة']['cash']]);
        $this->assertEquals([500, 700, -200, 0], [$rows['الإسكندرية']['revenue'], $rows['الإسكندرية']['expenses'], $rows['الإسكندرية']['net'], $rows['الإسكندرية']['cash']]);
        $this->assertEquals([40, 40], [$rows['بدون فرع']['revenue'], $rows['بدون فرع']['cash']]);

        $all = app(ReportService::class)->getIncomeStatement(null, $start, $end);
        $this->assertEquals([$all['revenue']['total'], $all['expenses']['total'], $all['net_income']], [$total['revenue'], $total['expenses'], $total['net']]);

        foreach ([1, 2] as $n) {
            $reports = app(ReportService::class)->forBranch($this->branch($n));
            $trial = $reports->getTrialBalance(null, $start, $end);
            $sheet = $reports->getBalanceSheet(null, $end);
            $this->assertTrue($trial['is_balanced'] && $sheet['is_balanced']);
            // التحويل بين الخزينتين يظهر بين الفرعين فقط
            $this->assertContains(ReportService::INTER_BRANCH, array_column($trial['accounts'], 'account_name'));
        }
        $consolidated = app(ReportService::class)->getTrialBalance(null, $start, $end);
        $this->assertNotContains(ReportService::INTER_BRANCH, array_column($consolidated['accounts'], 'account_name'));

        // اختيار الفرع يبقى أثناء التنقل، و0 يرجع للمجمع
        $revenue = fn (string $q, float $v) => $this->get('/finance/reports/income-statement?start_date='.$start->toDateString().'&end_date='.$end->toDateString().$q)
            ->assertOk()->assertInertia(fn (Assert $p) => $p->where('data.revenue.total', fn ($x) => (float) $x === $v)->etc());
        $revenue('&branch_id='.$this->branch(1), 1000.0);
        $revenue('', 1000.0);
        $revenue('&branch_id=0', 1540.0);
        $this->get('/finance/reports/branches')->assertOk();
        $this->get('/finance/reports/branches/export?format=xlsx')->assertOk();
        $this->get('/finance/reports/branches/export?format=pdf')->assertOk();
    }

    #[Test]
    public function locked_user_sees_and_posts_to_their_branch_only(): void
    {
        $mine = $this->entry('1101', '4100', 1000, $this->branch(1));
        $other = $this->entry('1102', '4100', 500, $this->branch(2));
        $make = fn (int $n) => Invoice::create([
            'tenant_id' => $this->tenant, 'client_id' => $this->b[$n]['client']->id, 'client_name' => "عميل $n", 'invoice_date' => now(), 'due_date' => now(),
            'subtotal' => 100, 'total' => 100, 'currency' => 'EGP', 'status' => 'draft', 'created_by' => $this->admin->id,
        ]);
        [$invoice, $foreign] = [$make(1), $make(2)];

        $this->actingAs($this->branchAccountant(1), 'web');
        $this->get(route('finance.journal-entries.show', $mine))->assertOk();
        $this->get(route('finance.journal-entries.show', $other))->assertForbidden();
        $this->get(route('finance.invoices.show', $foreign))->assertForbidden();
        $this->get(route('finance.invoices.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('invoices.data', 1)->where('invoices.data.0.id', $invoice->id)->where('stats.total', 1)->etc());
        // طلب فرع آخر من الرابط لا يغيّر شيئاً
        $this->get('/finance/reports/branches?branch_id='.$this->branch(2))
            ->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.name', 'القاهرة')->where('finance_branches.locked', true)->etc());
        $this->post(route('finance.journal-entries.store'), [
            'entry_date' => now()->toDateString(), 'description' => 'قيد', 'branch_id' => $this->branch(2),
            'lines' => [['account_id' => $this->id('1100'), 'debit_amount' => 1, 'credit_amount' => 0], ['account_id' => $this->id('4100'), 'debit_amount' => 0, 'credit_amount' => 1]],
        ])->assertSessionHasErrors('branch_id');

        // نطاق المقصور لا يتسرب لمن بعده
        $this->actingAs($this->admin, 'web');
        $this->get(route('finance.invoices.index'))->assertInertia(fn (Assert $p) => $p->has('invoices.data', 2)->etc());
    }

    #[Test]
    public function locked_user_cannot_save_any_document_on_another_branch(): void
    {
        $this->fundCash();
        $make = fn (int $n) => Invoice::create([
            'tenant_id' => $this->tenant, 'client_id' => $this->b[$n]['client']->id, 'client_name' => "عميل $n", 'invoice_date' => now(), 'due_date' => now(),
            'subtotal' => 100, 'total' => 100, 'currency' => 'EGP', 'status' => 'sent', 'created_by' => $this->admin->id,
        ]);
        [$own, $foreign] = [$make(1), $make(2)];
        $payment = fn (int $n) => Payment::create(['tenant_id' => $this->tenant, 'client_id' => $this->b[$n]['client']->id, 'client_name' => "عميل $n", 'amount' => 10, 'currency' => 'EGP', 'payment_date' => now(), 'payment_method' => 'cash', 'status' => 'completed', 'created_by' => $this->admin->id]);
        $payment(1);
        $payment(2);
        [$voucher, $foreignVoucher] = Voucher::orderBy('id')->pluck('id')->all();
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
        $center = CostCenter::idForProject($this->b[2]['project']->id);
        [$cash1, $cash2] = [$this->b[1]['cash']->id, $this->b[2]['cash']->id];
        $today = now()->toDateString();

        $this->actingAs($this->branchAccountant(1), 'web');
        foreach ([
            ['finance.invoices.store', [], ['client_id' => $this->b[2]['client']->id], 'client_id'],
            ['finance.payments.store', [], ['invoice_id' => $foreign->id], 'invoice_id'],
            ['finance.expenses.store', [], ['cost_center_id' => $center], 'cost_center_id'],
            ['finance.liabilities.store', [], ['project_id' => $this->b[2]['project']->id], 'project_id'],
            ['finance.supplier-payments.store', $supplier, ['bank_account_id' => $cash2], 'bank_account_id'],
            ['finance.treasury.transfers.store', [], ['from_bank_account_id' => $cash2, 'to_bank_account_id' => $cash1], 'from_bank_account_id'],
            ['finance.bank-accounts.store', [], ['branch_id' => $this->branch(2)], 'branch_id'],
            ['finance.journal-entries.store', [], ['lines' => [['account_id' => $this->id('4100')], ['account_id' => $this->id('1102')]]], 'lines.1.account_id'],
            ['finance.journal-entries.from-transaction', [], ['type' => 'invoice', 'source_id' => $foreign->id], 'source_id'],
        ] as [$route, $params, $data, $field]) {
            $this->post(route($route, $params), $data)->assertSessionHasErrors([$field => 'هذا الاختيار تابع لفرع آخر، وصلاحيتك على فرعك فقط']);
        }

        // مستندات فرعه تُحفظ، وما لا فرع له مقبول
        $free = Client::create(['tenant_id' => $this->tenant, 'name' => 'بلا فرع', 'status' => 'active']);
        foreach ([['project_id' => $this->b[1]['project']->id], []] as $link) {
            $this->post(route('finance.supplier-payments.store', $supplier), $link + ['amount' => 5, 'payment_date' => $today, 'payment_method' => 'cash', 'is_advance' => true])->assertSessionHasNoErrors();
        }
        $this->assertSame([$this->branch(1)], JournalEntry::latest('id')->limit(2)->pluck('branch_id')->unique()->values()->all());
        foreach ([[$own->id, $this->b[1]['client']->id], [null, $free->id]] as [$invoice, $client]) {
            $this->post(route('finance.payments.store'), ['invoice_id' => $invoice, 'client_id' => $client, 'client_name' => 'ع', 'amount' => 5, 'currency' => 'EGP', 'payment_date' => $today, 'payment_method' => 'cash', 'status' => 'completed'])->assertSessionHasNoErrors();
        }

        // السندات: فرعها من حركتها
        $this->get(route('finance.vouchers.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('vouchers.data', fn ($rows) => collect($rows)->pluck('id')->contains($voucher) && ! collect($rows)->pluck('id')->contains($foreignVoucher))->etc());
        $this->put(route('finance.vouchers.update', $voucher), ['book_number' => '7'])->assertSessionHasNoErrors();
        $this->put(route('finance.vouchers.update', $foreignVoucher), ['book_number' => '7'])->assertNotFound();
        $this->get(route('finance.cost-centers.create'))->assertInertia(fn (Assert $p) => $p->has('branches', 1)->etc());

        // غير المقصور لا يتأثر
        $this->actingAs($this->admin, 'web');
        $this->put(route('finance.vouchers.update', $foreignVoucher), ['book_number' => '8'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function supplier_payment_and_liability_carry_their_cost_center(): void
    {
        $this->fundCash();
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
        $center = CostCenter::idForProject($this->b[2]['project']->id);
        $this->post(route('finance.supplier-payments.store', $supplier), [
            'is_advance' => true,
            'amount' => 80, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash', 'project_id' => $this->b[2]['project']->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($center, SupplierPayment::latest('id')->first()->cost_center_id);
        $entry = JournalEntry::where('reference_id', SupplierPayment::latest('id')->value('id'))->latest('id')->with('lines')->first();
        $this->assertSame([$this->branch(2), $center], [$entry->branch_id, $entry->lines->first()->cost_center_id]);

        $general = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'G1', 'name' => 'إدارة الإسكندرية', 'branch_id' => $this->branch(2), 'is_active' => true]);
        $data = ['type' => 'rent', 'party' => 'المالك', 'description' => 'إيجار', 'amount' => 90, 'account_id' => $this->id('2100'), 'offset_account_id' => $this->id('5100'), 'issue_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'cost_center_id' => $general->id];
        $this->post(route('finance.liabilities.store'), $data)->assertSessionHasNoErrors();
        $entry = JournalEntry::where('reference_type', 'liability')->where('reference_id', Liability::value('id'))->with('lines')->first();
        $this->assertSame([$this->branch(2), $general->id], [$entry->branch_id, $entry->lines->firstWhere('debit_amount', '>', 0)->cost_center_id]);
        $this->post(route('finance.liabilities.store'), $data + ['project_id' => $this->b[1]['project']->id])->assertSessionHasErrors('cost_center_id');
    }

    #[Test]
    public function dragging_an_account_moves_it_with_its_children_and_refuses_bad_targets(): void
    {
        $make = fn (string $code, string $type = 'expenses', ?int $parent = null) => ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => $code, 'account_name' => $code, 'account_type' => $type, 'normal_balance' => 'Debit', 'is_active' => true, 'parent_account_id' => $parent]);
        [$a, $asset] = [$make('9001'), $make('9004', 'assets')];
        $b = $make('9002');
        $c = $make('9003', 'expenses', $b->id);
        $move = fn (ChartOfAccount $x, ?int $to) => $this->patch(route('finance.chart-of-accounts.move', $x), ['parent_account_id' => $to]);

        $move($b, $a->id)->assertSessionHasNoErrors();
        $this->assertSame([$a->id, 2, 3], [$b->fresh()->parent_account_id, $b->fresh()->level, $c->fresh()->level]);
        $move($a, $c->id)->assertSessionHasErrors('parent_account_id');
        $move($a, $a->id)->assertSessionHasErrors('parent_account_id');
        $move($a, $asset->id)->assertSessionHasErrors('parent_account_id');
        $move($b, null)->assertSessionHasNoErrors();
        $this->assertSame([null, 1, 2], [$b->fresh()->parent_account_id, $b->fresh()->level, $c->fresh()->level]);
        $this->get('/finance/chart-of-accounts?view=tree')->assertInertia(fn (Assert $p) => $p->has('accountTree.0.account_code')->etc());
    }

    #[Test]
    public function cheque_board_groups_open_and_closed_cheques(): void
    {
        foreach ([['in_hand', 100], ['in_hand', 50], ['collected', 70]] as $i => [$status, $amount]) {
            Cheque::create(['tenant_id' => $this->tenant, 'direction' => 'incoming', 'number' => "N$i", 'bank_name' => 'بنك', 'amount' => $amount, 'issue_date' => now(), 'due_date' => now()->addDays($i), 'client_id' => $this->b[1]['client']->id, 'status' => $status, 'created_by' => $this->admin->id]);
        }
        $this->get('/finance/cheques?view=board')->assertOk()->assertInertia(fn (Assert $p) => $p->has('board', 5)
            ->where('board.0.status', 'in_hand')->where('board.0.count', 2)->where('board.0.total', fn ($v) => (float) $v === 150.0)->has('board.0.cheques', 2)
            ->where('board.2.count', 1)->etc());
    }
}
