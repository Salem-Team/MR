<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ClientFileInvoice;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\ReportService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** التحصيل والفواتير تصل للدفاتر، وأرقام التقارير مطابقة لها. */
class LedgerPostingTest extends TestCase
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
        $lines = \App\Models\Finance\JournalEntryLine::where('account_id', $id)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return (float) ($lines->sum('debit_amount') - $lines->sum('credit_amount'));
    }

    private function collect(float $amount, ?Invoice $invoice = null): Payment
    {
        return Payment::create([
            'tenant_id' => $this->tenant, 'client_name' => 'ع', 'amount' => $amount, 'currency' => 'EGP', 'payment_method' => 'cash',
            'status' => 'completed', 'payment_date' => now(), 'invoice_id' => $invoice?->id,
        ]);
    }

    private function invoice(string $status): Invoice
    {
        return Invoice::create([
            'tenant_id' => $this->tenant, 'client_name' => 'ع', 'items' => [], 'subtotal' => 1000, 'total' => 1000,
            'invoice_date' => now(), 'due_date' => now()->addWeek(), 'status' => $status, 'created_by' => $this->admin->id,
        ]);
    }

    #[Test]
    public function a_manual_entry_is_saved_with_its_author(): void
    {
        [$a, $b] = ChartOfAccount::query()->where('is_active', true)->limit(2)->pluck('id')->all();
        $this->post('/finance/journal-entries', ['entry_date' => now()->toDateString(), 'description' => 'قيد يدوي', 'narration' => null, 'lines' => [
            ['account_id' => $a, 'debit_amount' => 50], ['account_id' => $b, 'credit_amount' => 50],
        ]])->assertRedirect('/finance/journal-entries')->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, (int) JournalEntry::query()->sole()->created_by);
    }

    #[Test]
    public function collection_without_invoice_is_revenue_and_reports_agree(): void
    {
        $this->collect(8000);

        $this->assertSame(8000.0, $this->balance('1100'));
        $this->assertSame(-8000.0, $this->balance('4100'));
        $this->assertSame(0.0, $this->balance('1200'));

        $reports = app(ReportService::class);
        $this->assertSame(8000.0, (float) $reports->getIncomeStatement()['revenue']['total']);

        $sheet = $reports->getBalanceSheet();
        $this->assertSame(8000.0, (float) $sheet['assets']['total']);
        $this->assertSame(['1100'], array_column($sheet['assets']['current'], 'account_code'));
        $this->assertTrue($sheet['is_balanced']);

        $flow = $reports->getCashFlow();
        $this->assertSame(0.0, (float) $flow['opening_balance']);
        $this->assertSame(8000.0, (float) $flow['closing_balance']);
    }

    #[Test]
    public function issued_invoice_is_revenue_and_its_collection_clears_receivable(): void
    {
        $draft = $this->invoice('draft');
        $this->assertSame(0.0, $this->balance('4100'));

        $draft->update(['status' => 'sent']);
        $this->assertSame(1000.0, $this->balance('1200'));
        $this->assertSame(-1000.0, $this->balance('4100'));

        $this->collect(400, $draft->fresh());
        $this->assertSame(600.0, $this->balance('1200'));
        $this->assertSame(-1000.0, $this->balance('4100'));

        $flow = app(ReportService::class)->getCashFlow();
        $this->assertSame(400.0, (float) $flow['operating_activities']['net']);
        $this->assertSame(400.0, (float) $flow['closing_balance']);
    }

    #[Test]
    public function cancelled_or_edited_invoice_does_not_keep_old_revenue(): void
    {
        $invoice = $this->invoice('sent');
        $invoice->update(['total' => 700]);
        $this->assertSame(-700.0, $this->balance('4100'));

        $invoice->update(['status' => 'cancelled']);
        $this->assertSame(0.0, $this->balance('4100'));
        $this->assertSame(0.0, $this->balance('1200'));
    }

    #[Test]
    public function client_file_collection_reaches_ledger_and_delete_reverses_it(): void
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'ع', 'phone' => '01000000000', 'status' => 'active']);
        $file = ClientFile::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'created_by' => $this->admin->id]);
        $invoice = ClientFileInvoice::create([
            'tenant_id' => $this->tenant, 'client_file_id' => $file->id, 'invoice_number' => 'CF-1', 'fees_total' => 500,
            'honorarium_total' => 0, 'grand_total' => 500, 'invoice_date' => now(), 'status' => 'sent', 'created_by' => $this->admin->id,
        ]);

        $this->post(route('finance.client-files.invoices.payments.store', [$file, $invoice]), [
            'amount' => 500, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance('1100'));
        $this->assertSame(-500.0, $this->balance('4100'));

        $payment = $invoice->payments()->firstOrFail();
        $this->delete(route('finance.client-files.invoices.payments.destroy', [$file, $invoice, $payment]));
        $this->assertSame(0.0, $this->balance('1100'));
        $this->assertSame(0.0, $this->balance('4100'));
        $this->assertSame(0, JournalEntry::where('status', 'draft')->count());
    }
}
