<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\CashTransfer;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\SupplierInvoice;
use App\Models\Finance\Voucher;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** حقول الملحق الفني: المشروع ومركز التكلفة والحساب المقابل والعميل والمورد والأستاذ العام والأقساط والمصادرة. */
class AnnexFieldsTest extends TestCase
{
    private int $tenant;

    private Client $client;

    private Project $project;

    private Supplier $supplier;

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
        $this->project = Project::create(['tenant_id' => $this->tenant, 'name' => 'مشروع', 'code' => 'PRJ-A-1', 'start_date' => now(), 'client_id' => $this->client->id]);
        $this->supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
        $this->bank = BankAccount::create([
            'tenant_id' => $this->tenant, 'account_name' => 'بنك', 'bank_name' => 'بنك', 'account_number' => '1', 'opening_date' => now(), 'currency' => 'EGP', 'status' => 'active',
            'account_id' => ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => '1110', 'account_name' => 'بنك', 'account_type' => 'assets', 'normal_balance' => 'Debit', 'is_active' => true])->id,
        ]);
    }

    private function account(string $type, int $skip = 0): ChartOfAccount
    {
        return ChartOfAccount::where('account_type', $type)->where('is_active', true)->orderBy('account_code')->skip($skip)->firstOrFail();
    }

    private function center(): int
    {
        return CostCenter::idForProject($this->project->id);
    }

    /** أسطر آخر قيد لمرجع معين. */
    private function linesOf(string $type, int $id)
    {
        $entry = JournalEntry::with('lines')->where('reference_type', $type)->where('reference_id', $id)->latest('id')->firstOrFail();
        $this->assertEqualsWithDelta($entry->lines->sum('debit_amount'), $entry->lines->sum('credit_amount'), 0.001);

        return $entry->lines;
    }

    #[Test]
    public function project_reaches_cheque_transfer_supplier_invoice_and_petty_cash_lines(): void
    {
        $today = now()->toDateString();
        $this->post(route('finance.cheques.store'), [
            'direction' => 'incoming', 'number' => 'C1', 'bank_name' => 'بنك', 'amount' => 100, 'issue_date' => $today, 'due_date' => $today,
            'party_name' => 'طرف', 'account_id' => $this->account('revenue')->id, 'project_id' => $this->project->id,
        ])->assertSessionHasNoErrors();
        $cheque = Cheque::latest('id')->first();
        $this->post(route('finance.cheques.move', $cheque), ['status' => 'collected', 'date' => $today, 'bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->center()], $this->linesOf('cheque', $cheque->id)->pluck('cost_center_id')->map(fn ($v) => (int) $v)->unique()->values()->all());

        $voucher = Voucher::where('source_type', 'cheque')->where('source_id', $cheque->id)->firstOrFail();
        $this->assertSame('receipt', $voucher->type);
        $this->get(route('finance.vouchers.print', $voucher->id))->assertOk();

        $this->post(route('finance.treasury.transfers.store'), [
            'from_bank_account_id' => $this->bank->id, 'amount' => 50, 'transfer_date' => $today, 'project_id' => $this->project->id,
        ])->assertSessionHasNoErrors();
        $transfer = CashTransfer::latest('id')->first();
        $this->assertSame($this->center(), (int) $this->linesOf('cash_transfer', $transfer->id)->first()->cost_center_id);

        $this->post(route('finance.supplier-invoices.store'), [
            'supplier_id' => $this->supplier->id, 'invoice_number' => 'S1', 'invoice_date' => $today, 'due_date' => $today,
            'account_id' => $this->account('expenses')->id, 'project_id' => $this->project->id, 'subtotal' => 200,
        ])->assertSessionHasNoErrors();
        $invoice = SupplierInvoice::latest('id')->first();
        $this->assertContains($this->center(), $this->linesOf('supplier_invoice', $invoice->id)->pluck('cost_center_id')->map(fn ($v) => (int) $v)->all());

        // مركز عام بلا مشروع
        $general = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'GEN-1', 'name' => 'عام', 'is_active' => true])->id;
        $this->post(route('finance.petty-cash.store'), [
            'expense_date' => $today, 'description' => 'نثرية', 'amount' => 30, 'currency' => 'EGP', 'employee_name' => 'موظف',
            'cost_center_id' => $general, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $petty = PettyCash::latest('id')->first();
        $this->post(route('finance.petty-cash.approve', $petty))->assertSessionHasNoErrors();
        $this->post(route('finance.petty-cash.reimburse', $petty))->assertSessionHasNoErrors();
        $this->assertContains($general, $this->linesOf('petty_cash', $petty->id)->pluck('cost_center_id')->map(fn ($v) => (int) $v)->all());
    }

    #[Test]
    public function receipt_without_invoice_posts_to_chosen_counter_account(): void
    {
        $counter = $this->account('liabilities');
        $this->post(route('finance.payments.store'), [
            'client_name' => 'طرف خارجي', 'amount' => 75, 'currency' => 'EGP', 'payment_method' => 'bank_transfer', 'bank_account_id' => $this->bank->id,
            'payment_date' => now()->toDateString(), 'status' => 'completed', 'counter_account_id' => $counter->id,
        ])->assertSessionHasNoErrors();
        $lines = $this->linesOf('payment', Payment::latest('id')->value('id'));
        $this->assertEqualsWithDelta(75, $lines->where('account_id', $counter->id)->sum('credit_amount'), 0.001);
    }

    #[Test]
    public function manual_journal_keeps_party_on_edit_and_ledger_filters_it(): void
    {
        $debit = $this->account('expenses');
        $credit = $this->account('liabilities');
        $payload = fn (string $text) => [
            'entry_date' => now()->toDateString(), 'description' => $text, 'lines' => [
                ['account_id' => $debit->id, 'debit_amount' => 40, 'credit_amount' => 0, 'cost_center_id' => $this->center(), 'client_id' => $this->client->id],
                ['account_id' => $credit->id, 'debit_amount' => 0, 'credit_amount' => 40, 'supplier_id' => $this->supplier->id],
            ],
        ];
        $this->post(route('finance.journal-entries.store'), $payload('قيد'))->assertSessionHasNoErrors();
        $entry = JournalEntry::latest('id')->first();
        $this->put(route('finance.journal-entries.update', $entry), $payload('قيد معدل'))->assertSessionHasNoErrors();

        $lines = JournalEntryLine::where('journal_entry_id', $entry->id)->get();
        $this->assertSame([$this->supplier->id], $lines->pluck('supplier_id')->filter()->map(fn ($v) => (int) $v)->values()->all());
        $this->assertSame([$this->client->id], $lines->pluck('client_id')->filter()->map(fn ($v) => (int) $v)->values()->all());

        $this->post(route('finance.journal-entries.post', $entry))->assertSessionHasNoErrors();
        foreach ([['supplier_id' => $this->supplier->id, 'account_id' => $credit->id], ['client_id' => $this->client->id, 'account_id' => $debit->id], ['cost_center_id' => $this->center(), 'account_id' => $debit->id]] as $query) {
            $this->get(route('finance.reports.general-ledger', $query))->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->has('data.entries', 1));
        }
        $other = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'آخر']);
        $this->get(route('finance.reports.general-ledger', ['supplier_id' => $other->id, 'account_id' => $credit->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('data.entries', 0));
    }

    #[Test]
    public function facility_installments_are_listed_and_cover_forfeit_posts_to_expense(): void
    {
        $today = now()->toDateString();
        $make = fn (string $kind, string $number, array $extra) => BankInstrument::create($extra + [
            'tenant_id' => $this->tenant, 'kind' => $kind, 'number' => $number, 'bank_name' => 'بنك', 'amount' => 1000, 'currency' => 'EGP', 'exchange_rate' => 1,
            'start_date' => now()->subMonth(), 'end_date' => now()->addYear(), 'status' => 'active', 'bank_account_id' => $this->bank->id,
        ]);

        $facility = $make('facility', 'F1', ['type' => array_key_first(BankInstrument::KINDS['facility']['types'])]);
        $this->post(route('finance.bank-instruments.movements.store', $facility->id), [
            'type' => 'repayment', 'amount' => 10, 'due_date' => now()->subDays(3)->toDateString(), 'installments' => 2, 'scheduled' => true,
        ])->assertSessionHasNoErrors();
        $this->get(route('finance.facilities.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('installments', 2)->where('installments.0.late', true));

        $guarantee = $make('guarantee', 'G1', ['type' => array_key_first(BankInstrument::KINDS['guarantee']['types']), 'beneficiary' => 'جهة']);
        $move = fn (array $data) => $this->post(route('finance.bank-instruments.movements.store', $guarantee->id), $data + ['due_date' => $today]);
        $move(['type' => 'cover_hold', 'amount' => 300, 'bank_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $move(['type' => 'forfeit', 'amount' => 100])->assertSessionHasErrors('account_id');
        $expense = $this->account('expenses');
        $move(['type' => 'forfeit', 'amount' => 100, 'account_id' => $expense->id])->assertSessionHasNoErrors();

        $forfeit = BankInstrumentMovement::where('type', 'forfeit')->firstOrFail();
        $this->assertEqualsWithDelta(100, $this->linesOf('bank_instrument', $forfeit->id)->where('account_id', $expense->id)->sum('debit_amount'), 0.001);
        $this->assertEqualsWithDelta(200, $guarantee->fresh()->position()['cover'], 0.001);
        $this->assertTrue(Voucher::where('source_type', 'bank_instrument')->where('source_id', '!=', $forfeit->id)->exists());
        $this->assertFalse(Voucher::where('source_type', 'bank_instrument')->where('source_id', $forfeit->id)->exists());
    }
}
