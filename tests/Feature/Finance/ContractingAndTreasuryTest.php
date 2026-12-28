<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\CashTransfer;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Liability;
use App\Models\Finance\LiabilityPayment;
use App\Models\Finance\Payment;
use App\Models\Finance\ProgressClaim;
use App\Models\Finance\SupplierInvoice;
use App\Models\Finance\Voucher;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\InventoryPostingService;
use App\Services\Finance\ReportService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** المستخلصات والموردين والالتزامات والخزينة والشيكات والمستندات البنكية: كل عملية قيدها متوازن ويُعكس كاملاً. */
class ContractingAndTreasuryTest extends TestCase
{
    private int $tenant;

    private Client $client;

    private Project $project;

    private Supplier $contractor;

    private BankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'السنة', 'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'status' => 'active']);
        $this->project = Project::create(['tenant_id' => $this->tenant, 'name' => 'مشروع', 'code' => 'PRJ-T-1', 'start_date' => now(), 'client_id' => $this->client->id]);
        $this->contractor = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مقاول', 'kind' => 'subcontractor']);
        $this->bank = BankAccount::create([
            'tenant_id' => $this->tenant, 'account_name' => 'بنك', 'bank_name' => 'بنك', 'account_number' => '1', 'opening_date' => now(), 'currency' => 'EGP', 'status' => 'active',
            'account_id' => ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => '1110', 'account_name' => 'بنك', 'account_type' => 'assets', 'normal_balance' => 'Debit', 'is_active' => true])->id,
        ]);
    }

    /** أرصدة (مدين − دائن) بأكواد الحسابات، مع التأكد أن كل قيد متوازن. */
    private function balances(string ...$codes): array
    {
        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertEqualsWithDelta($entry->lines->sum('debit_amount'), $entry->lines->sum('credit_amount'), 0.001, "قيد {$entry->entry_number}");
        }

        return array_map(fn ($code) => round((float) JournalEntryLine::query()
            ->where('account_id', ChartOfAccount::where('account_code', $code)->value('id') ?? 0)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->get()->sum(fn ($l) => $l->debit_amount - $l->credit_amount), 2) + 0.0, $codes);
    }

    private function id(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function owed(): float
    {
        return (float) (app(InventoryPostingService::class)->supplierBalances(now()->addYears(50))[$this->contractor->id] ?? 0);
    }

    private function claim(string $direction, array $extra = []): ProgressClaim
    {
        $this->post(route("finance.{$direction}-claims.store"), $extra + [
            'project_id' => $this->project->id, 'supplier_id' => $this->contractor->id, 'claim_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'items' => [['description' => 'بياض', 'unit' => 'م2', 'contract_quantity' => 100, 'previous_quantity' => 0, 'quantity' => 10, 'unit_price' => 100, 'amount' => 999999]],
            'retention_percent' => 5, 'tax_percent' => 14, 'withholding_percent' => 1, 'advance_deduction' => 0, 'other_deductions' => 0,
        ])->assertSessionHasNoErrors();

        return ProgressClaim::latest('id')->first();
    }

    private function approve(ProgressClaim $claim): \Illuminate\Testing\TestResponse
    {
        $this->post(route('finance.progress-claims.submit', $claim))->assertSessionHasNoErrors();

        return $this->post(route('finance.progress-claims.approve', $claim));
    }

    #[Test]
    public function a_client_claim_bills_the_net_and_books_the_gross_as_revenue(): void
    {
        Payment::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => 300, 'currency' => 'EGP',
            'payment_method' => 'cash', 'payment_date' => now(), 'status' => 'completed', 'is_advance' => true]);
        $this->assertSame([300.0, -300.0, 0.0], $this->balances('1100', '2300', '4100'));

        $claim = $this->claim('client', ['advance_deduction' => 200, 'other_deductions' => 50]);
        // 1000 + 140 ضريبة − 50 محتجز − 10 خصم وإضافة − 200 مقدم − 50 خصومات
        $this->assertSame([1000.0, 830.0], [$claim->gross, $claim->net]);
        $this->assertSame(0, Invoice::count());
        $this->post(route('finance.progress-claims.approve', $claim))->assertSessionHasErrors('error');

        $this->approve($claim)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertEquals(830, $invoice->total);
        $this->assertSame([830.0, 50.0, 10.0, -140.0, -100.0, -950.0], $this->balances('1200', '1250', '1260', '2210', '2300', '4100'));

        // كشف حساب العميل يطابق الذمم ناقص المقدم المتبقي
        $statement = app(ReportService::class)->getClientStatement($this->client->id, now()->startOfYear(), now());
        $this->assertEquals(730, $statement['closing_balance']);

        // فاتورة المستخلص لا تُلغى ولا تُحذف وحدها
        try {
            $invoice->delete();
            $this->fail('حُذفت فاتورة مستخلص معتمد');
        } catch (\Illuminate\Validation\ValidationException) {
        }

        $this->post(route('finance.progress-claims.release-retention', $claim), ['amount' => 60, 'date' => now()->toDateString()])->assertSessionHasErrors('error');
        $this->post(route('finance.progress-claims.release-retention', $claim), ['amount' => 50, 'date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([880.0, 0.0, -950.0], $this->balances('1200', '1250', '4100'));

        $payment = Payment::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_id' => $invoice->id, 'amount' => 830,
            'currency' => 'EGP', 'payment_method' => 'cash', 'payment_date' => now(), 'status' => 'completed']);
        $this->get(route('finance.progress-claims.show', $claim))->assertInertia(fn (AssertableInertia $p) => $p->where('summary.paid', fn ($v) => (float) $v === 830.0)->where('summary.remaining', fn ($v) => (float) $v === 50.0));
        $this->post(route('finance.progress-claims.cancel', $claim))->assertSessionHasErrors('error');

        $payment->update(['status' => 'cancelled']);
        $this->post(route('finance.progress-claims.cancel', $claim))->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());
        $this->assertSame([0.0, 0.0, 0.0, 0.0, -300.0, 0.0], $this->balances('1200', '1250', '1260', '2210', '2300', '4100'));
    }

    #[Test]
    public function an_advance_cannot_be_recovered_twice_and_totals_are_never_taken_from_the_form(): void
    {
        $claim = $this->claim('client', ['advance_deduction' => 100]);
        $this->approve($claim)->assertSessionHasErrors('error');
        $this->assertSame(['submitted', 0], [$claim->fresh()->status, Invoice::count()]);

        $this->post(route('finance.progress-claims.return', $claim))->assertSessionHasNoErrors();
        // لا مستخلص جديد وفي الأقدم مسودة
        $this->post(route('finance.client-claims.store'), $claim->only(['project_id', 'items']) + ['claim_date' => now()->toDateString(),
            'retention_percent' => 0, 'tax_percent' => 0, 'withholding_percent' => 0, 'advance_deduction' => 0, 'other_deductions' => 0])->assertSessionHasErrors('error');
        $this->delete(route('finance.progress-claims.destroy', $claim))->assertSessionHasNoErrors();
        $big = $this->claim('client', ['other_deductions' => 5000]);
        $this->post(route('finance.progress-claims.submit', $big))->assertSessionHasErrors('error');
    }

    #[Test]
    public function a_claim_whose_invoice_has_a_credit_note_cannot_be_cancelled(): void
    {
        $claim = $this->claim('client');
        $this->approve($claim)->assertSessionHasNoErrors();
        \App\Models\Finance\CreditNote::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_id' => Invoice::sole()->id,
            'credit_note_number' => 'CN-1', 'amount' => 10, 'currency' => 'EGP', 'status' => 'pending', 'issue_date' => now()]);

        $this->post(route('finance.progress-claims.cancel', $claim))->assertSessionHasErrors('error');
        $this->assertSame('approved', $claim->fresh()->status);
    }

    #[Test]
    public function a_subcontractor_claim_is_a_payable_that_carries_quantities_forward(): void
    {
        $this->fundCash();
        $this->post(route('finance.supplier-payments.store', $this->contractor), ['amount' => 200, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash', 'is_advance' => true])->assertSessionHasNoErrors();
        $claim = $this->claim('subcontractor', ['advance_deduction' => 200]);
        $this->approve($claim)->assertSessionHasNoErrors();
        // الصافي 880: التكلفة 1000 وضريبة 140، محتجز 50 وخصم 10، والمقدم سُدد من قبل
        $this->assertSame(880.0, $this->owed());
        $this->assertSame([1000.0, 140.0, -50.0, -10.0, -880.0, -200.0], $this->balances('5700', '1270', '2350', '2220', '2100', '1100'));

        $this->get(route('finance.subcontractor-claims.create', ['project_id' => $this->project->id, 'supplier_id' => $this->contractor->id]))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('previous.items.0.previous_quantity', fn ($v) => (float) $v === 10.0)->where('previous.items.0.quantity', 0));

        $this->post(route('finance.progress-claims.release-retention', $claim), ['amount' => 50, 'date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([930.0, 0.0], [$this->owed(), $this->balances('2350')[0]]);
        $this->get(route('finance.subcontractor-claims.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('claims.data.0.remaining', fn ($v) => (float) $v === 930.0));

        $next = $this->claim('subcontractor');
        $this->post(route('finance.progress-claims.cancel', $claim))->assertSessionHasErrors('error');
        $this->delete(route('finance.progress-claims.destroy', $next))->assertSessionHasNoErrors();
        $this->post(route('finance.progress-claims.cancel', $claim))->assertSessionHasNoErrors();
        $this->assertSame([-200.0, 0.0, 0.0, 0.0], [$this->owed(), ...$this->balances('5700', '1270', '2350')]);
        $this->assertNotSame($next->number, $this->claim('subcontractor')->number);
    }

    #[Test]
    public function a_supplier_invoice_is_due_on_its_date_and_can_be_edited_and_deleted(): void
    {
        $data = ['supplier_id' => $this->contractor->id, 'invoice_number' => 'A1', 'invoice_date' => now()->subDays(40)->max(now()->startOfYear())->toDateString(), 'due_date' => now()->addDays(10)->toDateString(),
            'account_id' => $this->id('5200'), 'subtotal' => 100, 'tax_amount' => 14];
        $this->post(route('finance.supplier-invoices.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('finance.supplier-invoices.store'), $data)->assertSessionHasErrors('invoice_number');
        $this->assertSame([-114.0, 100.0, 14.0], $this->balances('2100', '5200', '1270'));

        $aging = app(InventoryPostingService::class)->payableAging(now());
        $this->assertSame($data['due_date'], $aging['invoices'][0]['due_date']);
        $this->assertLessThanOrEqual(0, $aging['invoices'][0]['days_past_due']);

        $invoice = SupplierInvoice::sole();
        $this->put(route('finance.supplier-invoices.update', $invoice), ['subtotal' => 200, 'tax_amount' => 0] + $data)->assertSessionHasNoErrors();
        $this->assertSame([-200.0, 200.0, 0.0], $this->balances('2100', '5200', '1270'));
        $this->get(route('finance.suppliers.show', $this->contractor))->assertInertia(fn (AssertableInertia $p) => $p->where('statement.closing', fn ($v) => (float) $v === 200.0));
        $this->get(route('finance.suppliers.index'))->assertOk();
        $this->delete(route('finance.supplier-invoices.destroy', $invoice))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], $this->balances('2100', '5200'));
    }

    #[Test]
    public function a_received_order_invoice_posts_only_the_difference(): void
    {
        $order = \App\Models\SupplyOrder::create(['tenant_id' => $this->tenant, 'supplier_id' => $this->contractor->id, 'number' => 'S1', 'status' => 'new', 'requested_at' => now(), 'client_id' => $this->client->id]);
        $data = ['supplier_id' => $this->contractor->id, 'invoice_number' => 'B1', 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'supply_order_id' => $order->id, 'account_id' => $this->id('5200'), 'subtotal' => 110, 'tax_amount' => 14];
        $this->post(route('finance.supplier-invoices.store'), $data)->assertSessionHasErrors('error');
        $this->assertSame(0, SupplierInvoice::count());

        // قيد الاستلام كما يسجله المخزون
        $service = app(\App\Services\Finance\JournalEntryService::class);
        $entry = $service->createEntry(['tenant_id' => $this->tenant, 'entry_date' => now(), 'description' => 'استلام', 'reference_type' => \App\Models\SupplyOrder::class, 'reference_id' => $order->id], [
            ['account_id' => $this->id('1300'), 'debit_amount' => 100, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $this->id('2100'), 'debit_amount' => 0, 'credit_amount' => 100, 'line_order' => 2, 'supplier_id' => $this->contractor->id],
        ]);
        $service->postEntry($entry->fresh(), auth()->id());
        $this->post(route('finance.supplier-invoices.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame([-124.0, 10.0, 14.0], $this->balances('2100', '5200', '1270'));
    }

    #[Test]
    public function a_liability_is_split_into_installments_paid_and_reversed(): void
    {
        $data = ['type' => 'rent', 'party' => 'المالك', 'description' => 'إيجار', 'amount' => 100, 'account_id' => $this->id('2100'), 'offset_account_id' => $this->id('5200'),
            'issue_date' => now()->startOfYear()->toDateString(), 'due_date' => now()->startOfYear()->toDateString(), 'installments' => 3];
        $this->post(route('finance.liabilities.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(3, Liability::count());
        $this->assertSame([-300.0, 300.0], $this->balances('2100', '5200'));

        $first = Liability::orderBy('due_date')->first();
        $pay = ['amount' => 101, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash'];
        $this->post(route('finance.liabilities.pay', $first), $pay)->assertSessionHasErrors('error');
        $this->post(route('finance.liabilities.pay', $first), ['amount' => 60, 'payment_method' => 'bank_transfer'] + $pay)->assertSessionHasErrors('bank_account_id');
        $this->post(route('finance.liabilities.pay', $first), ['amount' => 60, 'payment_method' => 'bank_transfer', 'bank_account_id' => $this->bank->id] + $pay)->assertSessionHasNoErrors();
        $this->assertSame([-60.0, -240.0], $this->balances('1110', '2100'));
        $this->assertSame(1, Voucher::where('type', 'payment')->count());
        $this->get(route('finance.vouchers.index'))->assertOk();
        $this->delete(route('finance.liabilities.destroy', $first))->assertSessionHasErrors('error');
        $this->get(route('finance.liabilities.index', ['status' => 'open']))->assertInertia(fn (AssertableInertia $p) => $p->has('rows', 3)->where('totals.remaining', fn ($v) => (float) $v === 240.0));

        $this->delete(route('finance.liabilities.payments.destroy', LiabilityPayment::sole()))->assertSessionHasNoErrors();
        $this->delete(route('finance.liabilities.destroy', $first))->assertSessionHasNoErrors();
        $this->assertSame([0.0, -200.0, 200.0], $this->balances('1110', '2100', '5200'));
    }

    #[Test]
    public function a_treasury_gets_its_own_ledger_account_and_transfers_move_cash(): void
    {
        $this->post(route('finance.bank-accounts.store'), ['kind' => 'cash', 'account_name' => 'خزينة الفرع', 'currency' => 'EGP', 'opening_date' => now()->toDateString(), 'opening_balance' => 0, 'status' => 'active'])->assertSessionHasNoErrors();
        $treasury = BankAccount::where('kind', 'cash')->sole();
        $this->assertNotNull($treasury->account_id);

        $today = now()->toDateString();
        ChartOfAccount::where('account_code', '1100')->first()->update(['opening_balance' => 500]);
        $this->post(route('finance.treasury.transfers.store'), ['from_bank_account_id' => null, 'to_bank_account_id' => null, 'amount' => 5, 'transfer_date' => $today])->assertSessionHasErrors('error');
        $this->post(route('finance.treasury.transfers.store'), ['from_bank_account_id' => null, 'to_bank_account_id' => $treasury->id, 'amount' => 500, 'transfer_date' => $today])->assertSessionHasNoErrors();
        $this->post(route('finance.treasury.transfers.store'), ['from_bank_account_id' => $treasury->id, 'to_bank_account_id' => $this->bank->id, 'amount' => 200, 'transfer_date' => $today])->assertSessionHasNoErrors();
        $this->assertSame(['تحويل', 'إيداع'], CashTransfer::orderBy('id')->get()->map->type_label->all());

        // سداد نقدي من خزينة الفرع لا من الرئيسية
        $this->post(route('finance.supplier-payments.store', $this->contractor), ['amount' => 50, 'payment_date' => $today, 'payment_method' => 'cash', 'bank_account_id' => $treasury->id, 'is_advance' => true])->assertSessionHasNoErrors();
        $this->assertSame([-500.0, 250.0, 200.0], $this->balances('1100', $treasury->account->account_code, '1110'));

        $this->get(route('finance.treasury.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('accounts', 3)->has('transfers', 2)
            ->where('accounts', fn ($rows) => (float) collect($rows)->firstWhere('name', 'خزينة الفرع')['closing'] === 250.0));
        $this->delete(route('finance.bank-accounts.destroy', $treasury));
        $this->assertNotNull(BankAccount::find($treasury->id));
        $this->delete(route('finance.treasury.transfers.destroy', CashTransfer::latest('id')->first()))->assertSessionHasNoErrors();
        $this->assertSame([450.0, 0.0], $this->balances($treasury->account->account_code, '1110'));
    }

    #[Test]
    public function a_transfer_never_takes_cash_below_zero(): void
    {
        $this->post(route('finance.bank-accounts.store'), ['kind' => 'cash', 'account_name' => 'خزينة', 'currency' => 'EGP', 'opening_date' => now()->subDays(9)->toDateString(), 'opening_balance' => 100, 'status' => 'active'])->assertSessionHasNoErrors();
        $cash = BankAccount::where('kind', 'cash')->sole()->id;
        $move = fn (?int $from, ?int $to, float $amount, int $daysAgo = 0) => $this->post(route('finance.treasury.transfers.store'), [
            'from_bank_account_id' => $from, 'to_bank_account_id' => $to, 'amount' => $amount, 'transfer_date' => now()->subDays($daysAgo)->toDateString(),
        ]);
        $count = fn () => CashTransfer::count();

        $move(null, $cash, 1)->assertSessionHasErrors('ledger'); // النقدية الرئيسية فارغة
        $move($cash, $this->bank->id, 100.01)->assertSessionHasErrors('ledger');
        $this->assertSame(0, $count());
        $move($cash, $this->bank->id, 60)->assertSessionHasNoErrors();
        // بتاريخ سابق كان الرصيد 100، لكن الصرف اللاحق يترك 40 فقط
        $move($cash, $this->bank->id, 50, 1)->assertSessionHasErrors('ledger');
        $move($cash, $this->bank->id, 40, 1)->assertSessionHasNoErrors();
        // البنك قد يكون على المكشوف؛ وما دخل اليوم لا يُصرف بتاريخ أمس (رصيد آخر أمس 60)
        $move($this->bank->id, $cash, 500)->assertSessionHasNoErrors();
        $in = CashTransfer::latest('id')->first();
        $move($cash, $this->bank->id, 61, 1)->assertSessionHasErrors('ledger');
        $move($cash, $this->bank->id, 450)->assertSessionHasNoErrors();
        $out = CashTransfer::latest('id')->first();
        // حذف الوارد بعد صرفه يكشف الخزينة؛ يُحذف المنصرف أولاً
        $this->delete(route('finance.treasury.transfers.destroy', $in))->assertSessionHasErrors('ledger');
        $this->delete(route('finance.treasury.transfers.destroy', $out))->assertSessionHasNoErrors();
        $this->delete(route('finance.treasury.transfers.destroy', $in))->assertSessionHasNoErrors();
        $this->assertSame(2, $count());
    }

    #[Test]
    public function cash_payments_and_expenses_never_take_cash_below_zero(): void
    {
        $this->fundCash(100);
        $day = fn (int $ago) => now()->subDays($ago)->toDateString();
        $pay = fn (float $amount, array $x = []) => $this->post(route('finance.supplier-payments.store', $this->contractor), $x + ['amount' => $amount, 'payment_date' => $day(0), 'payment_method' => 'cash', 'is_advance' => true]);
        $expense = fn (float $amount, int $ago = 0) => ['title' => 'مصروف', 'category' => 'other', 'description' => 'مصروف', 'amount' => $amount, 'currency' => 'EGP', 'expense_date' => $day($ago), 'payment_method' => 'cash', 'status' => 'approved'];

        $pay(100.01)->assertSessionHasErrors('ledger');
        $this->assertSame([0, 0], [SupplierPayment::count(), JournalEntry::count()]);
        $this->post(route('finance.expenses.store'), $expense(101))->assertSessionHasErrors('ledger');
        $this->assertSame(0, Expense::count());

        // مصروف قديم: تعديله لا يُحسب صرفاً مرتين
        $this->post(route('finance.expenses.store'), $expense(80, 1))->assertSessionHasNoErrors();
        $row = Expense::sole();
        $row->update(['amount' => 90]);
        $this->assertSame([-90.0], $this->balances('1100'));
        $this->assertThrows(fn () => $row->update(['amount' => 101]), \Illuminate\Validation\ValidationException::class);
        $pay(11)->assertSessionHasErrors('ledger');
        // الرحلة: القيد مع الحفظ لا في الطابور، فالرفض يصل للمستخدم ويوقف الحفظ
        $trip = (new \App\Models\Trip)->forceFill(['id' => 1, 'tenant_id' => $this->tenant, 'trip_name' => 'رحلة', 'trip_date' => $day(0), 'cost' => 11, 'payment_method' => 'cash']);
        $this->assertThrows(fn () => event(new \App\Events\Transport\TripCreated($trip)), \Illuminate\Validation\ValidationException::class, 'لا يكفي');
        $this->assertNotInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, app(\App\Listeners\Transport\CreateTripEntry::class));
        $pay(10)->assertSessionHasNoErrors();

        // البنك على المكشوف، والقيد اليدوي للمحاسب: مسموحان
        $pay(500, ['payment_method' => 'bank_transfer', 'bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([-100.0, -500.0], $this->balances('1100', '1110'));
        $id = fn (string $code) => ChartOfAccount::where('account_code', $code)->value('id');
        $this->post(route('finance.journal-entries.store'), ['entry_date' => $day(0), 'description' => 'تصحيح', 'lines' => [
            ['account_id' => $id('5200'), 'debit_amount' => 5, 'credit_amount' => 0], ['account_id' => $id('1100'), 'debit_amount' => 0, 'credit_amount' => 5],
        ]])->assertSessionHasNoErrors();
        $entry = JournalEntry::latest('id')->first();
        if ($entry->status !== 'posted') {
            $this->post(route('finance.journal-entries.post', $entry))->assertSessionHasNoErrors();
        }
        $this->assertSame([-105.0], $this->balances('1100'));
    }

    #[Test]
    public function a_cheque_touches_the_books_only_when_it_clears_and_a_bounce_undoes_it(): void
    {
        $base = ['number' => '100', 'bank_name' => 'مصر', 'amount' => 70, 'issue_date' => now()->toDateString(), 'due_date' => now()->toDateString()];
        $this->post(route('finance.cheques.store'), $base + ['direction' => 'incoming', 'client_id' => $this->client->id])->assertSessionHasNoErrors();
        $cheque = Cheque::sole();
        $this->assertSame(0, JournalEntry::count());

        $move = fn (Cheque $c, string $to, array $x = []) => $this->post(route('finance.cheques.move', $c), ['status' => $to] + $x);
        $move($cheque, 'collected')->assertSessionHasErrors('error');
        $move($cheque, 'deposited', ['bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $move($cheque, 'cleared')->assertSessionHasErrors('error');
        $move($cheque, 'collected')->assertSessionHasNoErrors();
        $this->assertSame([70.0], $this->balances('1110'));
        $this->put(route('finance.cheques.update', $cheque), $base + ['direction' => 'incoming', 'client_id' => $this->client->id])->assertSessionHasErrors('error');

        // إلغاء التحصيل من صفحة المدفوعات يعيد الشيك تحت التحصيل
        Payment::sole()->update(['status' => 'cancelled']);
        $this->assertSame('deposited', $cheque->fresh()->status);
        $move($cheque, 'collected')->assertSessionHasNoErrors();
        $move($cheque, 'bounced')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0, 'bounced'], [$this->balances('1110')[0], Payment::where('status', 'completed')->count(), $cheque->fresh()->status]);

        $this->post(route('finance.cheques.store'), $base + ['direction' => 'outgoing', 'supplier_id' => $this->contractor->id, 'bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $out = Cheque::latest('id')->first();
        $move($out, 'cleared')->assertSessionHasNoErrors();
        $this->assertSame([-70.0, -70.0], [$this->balances('1110')[0], $this->owed()]);
        $move($out, 'bounced')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0], [$this->owed(), SupplierPayment::count()]);
        $this->assertSame('bounced', $out->fresh()->status);

        $this->post(route('finance.cheques.store'), $base + ['direction' => 'incoming'])->assertSessionHasErrors(['party_name', 'account_id']);
        $this->post(route('finance.cheques.store'), $base + ['direction' => 'incoming', 'party_name' => 'شريك', 'account_id' => $this->id('3100')])->assertSessionHasNoErrors();
        $other = Cheque::latest('id')->first();
        $move($other, 'collected', ['bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([70.0, -70.0], $this->balances('1110', '3100'));
        $move($other, 'bounced')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], $this->balances('1110', '3100'));
    }

    #[Test]
    public function editing_an_advance_payment_keeps_it_an_advance(): void
    {
        $payment = Payment::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => $this->client->name, 'amount' => 50, 'currency' => 'EGP',
            'payment_method' => 'cash', 'payment_date' => now(), 'status' => 'completed', 'is_advance' => true]);

        $this->get(route('finance.payments.edit', $payment))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('payment.is_advance', true)->has('payment.bank_account_id')->has('payment.cost_center_id')->has('bankAccounts', 1));
    }

    private function instrument(string $path, array $data): BankInstrument
    {
        $this->post("/finance/{$path}", $data + ['number' => 'N1', 'bank_name' => 'مصر', 'bank_account_id' => $this->bank->id, 'amount' => 1000, 'currency' => 'EGP', 'exchange_rate' => 1,
            'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString()])->assertSessionHasNoErrors();

        return BankInstrument::latest('id')->first();
    }

    private function movement(BankInstrument $i, string $type, float $amount, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('finance.bank-instruments.movements.store', $i), $extra + ['type' => $type, 'amount' => $amount, 'due_date' => now()->toDateString()]);
    }

    #[Test]
    public function a_facility_tracks_used_and_scheduled_installments(): void
    {
        $f = $this->instrument('facilities', ['type' => 'loan', 'status' => 'active']);
        $this->movement($f, 'drawdown', 1001)->assertSessionHasErrors('error');
        $this->movement($f, 'drawdown', 600)->assertSessionHasNoErrors();
        $this->movement($f, 'fee', 20)->assertSessionHasNoErrors();
        $this->movement($f, 'repayment', 300, ['scheduled' => true, 'installments' => 2, 'due_date' => now()->startOfYear()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([580.0, -600.0, 20.0], $this->balances('1110', '2500', '5800'));

        $installment = BankInstrumentMovement::whereNull('posted_on')->first();
        $post = route('finance.bank-instruments.movements.post', $installment);
        $this->post($post, ['date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post($post, ['date' => now()->toDateString()])->assertSessionHasErrors('error');
        $this->assertSame([280.0, -300.0], $this->balances('1110', '2500'));
        $this->assertEquals(['used' => 300, 'available' => 700, 'cover' => 0, 'fees' => 20], $f->fresh('movements')->position());

        $row = ['type' => 'loan', 'status' => 'closed', 'number' => 'N1', 'bank_name' => 'مصر', 'amount' => 1000, 'currency' => 'EGP', 'exchange_rate' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString()];
        $this->put(route('finance.bank-instruments.update', $f), $row)->assertSessionHasErrors('status');
        $drawdown = BankInstrumentMovement::where('type', 'drawdown')->sole();
        $this->delete(route('finance.bank-instruments.movements.destroy', $drawdown))->assertSessionHasErrors('error');
        $this->assertNotNull($drawdown->fresh());
        $this->delete(route('finance.bank-instruments.destroy', $f))->assertSessionHasErrors('error');
    }

    #[Test]
    public function guarantee_cover_is_held_and_released_and_an_lc_pays_its_supplier_in_foreign_currency(): void
    {
        $g = $this->instrument('guarantees', ['type' => 'performance', 'status' => 'active', 'beneficiary' => 'جهة']);
        $this->movement($g, 'cover_hold', 250)->assertSessionHasNoErrors();
        $this->movement($g, 'cover_release', 300)->assertSessionHasErrors('error');
        $this->movement($g, 'cover_release', 100)->assertSessionHasNoErrors();
        $this->movement($g, 'amendment', 100, ['end_date' => now()->addYears(2)->toDateString()])->assertSessionHasErrors('amount');
        $this->movement($g, 'amendment', 1500, ['end_date' => now()->addYears(2)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([-150.0, 150.0, 1500.0, now()->addYears(2)->toDateString()], [...$this->balances('1110', '1700'), $g->fresh()->amount, $g->fresh()->end_date->toDateString()]);

        $lc = $this->instrument('letters-of-credit', ['type' => 'foreign', 'status' => 'opened', 'supplier_id' => $this->contractor->id, 'currency' => 'USD', 'exchange_rate' => 50, 'number' => 'L1',
            'documents' => [['name' => 'بوليصة الشحن', 'received' => false]]]);
        $this->movement($lc, 'payment', 10, ['exchange_rate' => 48])->assertSessionHasNoErrors();
        $this->assertSame([-630.0, -480.0, 990.0], [$this->balances('1110')[0], $this->owed(), $lc->fresh('movements')->position()['available']]);

        foreach (['guarantees', 'letters-of-credit', 'facilities'] as $path) {
            $this->get("/finance/{$path}")->assertOk();
        }
        $this->get(route('finance.bank-instruments.show', $lc))->assertOk();
    }

    #[Test]
    public function exports_download_and_money_blind_users_are_refused(): void
    {
        $claim = $this->claim('client');
        foreach (['client-claims', 'subcontractor-claims', 'suppliers', 'suppliers/'.$this->contractor->id, 'liabilities', 'treasury', 'cheques', 'facilities', 'guarantees', 'letters-of-credit'] as $path) {
            $this->get("/finance/{$path}/export?format=xlsx")->assertOk();
        }
        $this->get('/finance/treasury/export?format=xlsx&report=movements')->assertOk();
        $this->get('/finance/liabilities/export?format=pdf')->assertOk();
        $this->get(route('finance.progress-claims.print', $claim))->assertOk();

        $blind = Role::create(['name' => 'blind', 'slug' => 'blind-x', 'tenant_id' => $this->tenant]);
        $blind->permissions()->sync(Permission::withoutGlobalScopes()->where('slug', 'like', 'finance.%')->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$blind->id]);
        Cache::flush();
        $this->actingAs($user->fresh(), 'web');
        foreach (['client-claims', 'subcontractor-claims', 'progress-claims/'.$claim->id, 'suppliers', 'supplier-invoices', 'liabilities', 'treasury', 'cheques', 'facilities', 'guarantees', 'letters-of-credit'] as $path) {
            $this->getJson("/finance/{$path}")->assertForbidden();
        }
    }
}
