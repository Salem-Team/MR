<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ClientFileInvoice;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\PettyCash;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\JournalEntryService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** التحصيل على عهدة: القيد على 1300، رصيد العهدة، التسوية، العكس، والحالات المرفوضة. */
class CustodyCollectionTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    private function balance(string $code): float
    {
        $id = ChartOfAccount::where('account_code', $code)->value('id');
        $lines = JournalEntryLine::where('account_id', $id)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return (float) ($lines->sum('debit_amount') - $lines->sum('credit_amount'));
    }

    private function custody(string $status = Custody::STATUS_APPROVED, float $amount = 1000): Custody
    {
        return Custody::create([
            'tenant_id' => $this->tenant, 'employee_id' => $this->admin->id, 'amount' => $amount,
            'status' => $status, 'given_at' => now(), 'created_by' => $this->admin->id,
        ]);
    }

    private function payload(Custody $custody, float $amount = 300): array
    {
        return [
            'client_name' => 'ع', 'amount' => $amount, 'currency' => 'EGP', 'payment_method' => 'custody',
            'custody_id' => $custody->id, 'status' => 'completed', 'payment_date' => now()->toDateString(),
        ];
    }

    private function fileInvoice(): array
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'ع', 'phone' => '01000000000', 'status' => 'active']);
        $file = ClientFile::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'created_by' => $this->admin->id]);
        $invoice = ClientFileInvoice::create([
            'tenant_id' => $this->tenant, 'client_file_id' => $file->id, 'invoice_number' => 'CF-9', 'fees_total' => 500,
            'honorarium_total' => 0, 'grand_total' => 500, 'invoice_date' => now(), 'status' => 'sent', 'created_by' => $this->admin->id,
        ]);

        return [$file, $invoice];
    }

    #[Test]
    public function payment_on_custody_debits_custody_account_and_raises_balance(): void
    {
        $custody = $this->custody();

        $this->post(route('finance.payments.store'), $this->payload($custody))->assertSessionHasNoErrors();

        $this->assertSame(300.0, $this->balance('1300'));
        $this->assertSame(0.0, $this->balance('1100'));
        $this->assertSame(-300.0, $this->balance('4100'));
        $custody->refresh();
        $this->assertSame(300.0, (float) $custody->collected_amount);
        $this->assertSame(1300.0, (float) $custody->remaining_amount);
        $this->assertSame(1300.0, $custody->availableAmount());
        $this->assertSame('custody', Payment::first()->payment_method);
    }

    #[Test]
    public function client_file_payment_on_custody_posts_to_custody_and_delete_reverses(): void
    {
        $custody = $this->custody();
        [$file, $invoice] = $this->fileInvoice();

        $this->post(route('finance.client-files.invoices.payments.store', [$file, $invoice]), [
            'amount' => 500, 'payment_date' => now()->toDateString(), 'payment_method' => 'custody', 'custody_id' => $custody->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance('1300'));
        $this->assertSame(500.0, (float) $custody->fresh()->collected_amount);

        $payment = $invoice->payments()->firstOrFail();
        $this->delete(route('finance.client-files.invoices.payments.destroy', [$file, $invoice, $payment]));
        $this->assertSame(0.0, $this->balance('1300'));
        $this->assertSame(0.0, (float) $custody->fresh()->collected_amount);
    }

    #[Test]
    public function expense_limit_includes_collections_and_settlement_clears_custody_account(): void
    {
        $custody = $this->custody(Custody::STATUS_APPROVED, 100);
        $this->post(route('finance.payments.store'), $this->payload($custody, 400))->assertSessionHasNoErrors();

        $this->post(route('custodies.add-expense', $custody), [
            'type' => 'expenses', 'expense_category' => 'other', 'amount' => 450, 'description' => 'بند',
            'expense_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertSame('cash', CustodyExpense::first()->payment_method);
        $this->post(route('custodies.expenses.approve', [$custody, CustodyExpense::first()]))->assertSessionHasNoErrors();
        $this->assertSame(50.0, (float) $custody->fresh()->remaining_amount);

        $this->post(route('custodies.add-expense', $custody), [
            'type' => 'expenses', 'expense_category' => 'other', 'amount' => 100, 'description' => 'زيادة',
            'expense_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasErrors('error');

        // المعتمد رُحّل وقت اعتماده فلا يتكرر في التسوية
        $this->assertNull(app(JournalEntryService::class)->createCustodySettlementEntry($custody->fresh()));
        $this->assertSame(400.0 - 450.0, $this->balance('1300'));
    }

    #[Test]
    public function editing_and_deleting_reverse_the_custody_entry(): void
    {
        $custody = $this->custody();
        $this->post(route('finance.payments.store'), $this->payload($custody, 300));
        $payment = Payment::firstOrFail();

        $this->put(route('finance.payments.update', $payment), $this->payload($custody, 500))->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance('1300'));
        $this->assertSame(500.0, (float) $custody->fresh()->collected_amount);

        // تحويلها لنقدي يعيد العهدة لأصلها ويدخل النقدية
        $this->put(route('finance.payments.update', $payment), array_merge($this->payload($custody, 500), ['payment_method' => 'cash', 'custody_id' => null]))
            ->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('1300'));
        $this->assertSame(0.0, (float) $custody->fresh()->collected_amount);

        $this->put(route('finance.payments.update', $payment), $this->payload($custody, 500));
        $this->delete(route('finance.payments.destroy', $payment));
        $this->assertSame(0.0, $this->balance('1300'));
        $this->assertSame(0.0, (float) $custody->fresh()->collected_amount);
    }

    #[Test]
    public function collection_is_rejected_on_unavailable_custodies(): void
    {
        foreach ([Custody::STATUS_PENDING_ADMIN_APPROVAL, Custody::STATUS_CLOSED, Custody::STATUS_SETTLED] as $status) {
            $this->post(route('finance.payments.store'), $this->payload($this->custody($status)))
                ->assertSessionHasErrors('custody_id');
        }
        $this->post(route('finance.payments.store'), array_merge($this->payload($this->custody()), ['custody_id' => null]))
            ->assertSessionHasErrors('custody_id');
        $this->assertSame(0, Payment::count());
    }

    #[Test]
    public function settled_custody_blocks_deleting_its_collection(): void
    {
        $custody = $this->custody();
        $this->post(route('finance.payments.store'), $this->payload($custody));
        $custody->update(['status' => Custody::STATUS_SETTLED]);

        $this->delete(route('finance.payments.destroy', Payment::firstOrFail()))->assertSessionHasErrors('error');
        $this->assertSame(1, Payment::count());
        $this->assertSame(300.0, $this->balance('1300'));
    }

    #[Test]
    public function payment_method_is_saved_on_custody_and_petty_cash(): void
    {
        \App\Models\Finance\BankAccount::create([
            'account_name' => 'بنك', 'bank_name' => 'ب', 'account_number' => '1', 'currency' => 'EGP', 'status' => 'active',
            'account_id' => ChartOfAccount::where('account_code', '1100')->value('id'),
        ]);
        $this->post(route('custodies.store'), [
            'amount' => 100, 'employee_id' => $this->admin->id, 'payment_method' => 'bank_transfer',
        ])->assertSessionHasNoErrors();
        $this->assertSame('bank_transfer', Custody::latest('id')->first()->payment_method);

        $this->post(route('finance.petty-cash.store'), [
            'expense_date' => now()->toDateString(), 'description' => 'ن', 'amount' => 10, 'currency' => 'EGP',
            'employee_name' => 'م', 'payment_method' => 'cheque',
        ])->assertSessionHasNoErrors();
        $this->assertSame('cheque', PettyCash::first()->payment_method);

        $this->post(route('finance.petty-cash.store'), [
            'expense_date' => now()->toDateString(), 'description' => 'ن', 'amount' => 10, 'currency' => 'EGP',
            'employee_name' => 'م', 'payment_method' => 'bogus',
        ])->assertSessionHasErrors('payment_method');
    }
}
