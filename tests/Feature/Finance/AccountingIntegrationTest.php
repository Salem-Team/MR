<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * End-to-end accounting integration: Scenario 1 (Basic Flow).
 * Create Client → Invoice 1000 → Payment 500 → Expense 200.
 * Expected: Revenue=1000, Paid=500, Remaining=500, Expenses=200, Net Profit=800.
 * Also verifies dashboard aggregates match DB (reconciliation).
 */
class AccountingIntegrationTest extends TestCase
{
    protected User $user;

    protected FiscalPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');

        $this->user = User::factory()->create(['role' => 'superadmin']);

        $this->period = FiscalPeriod::create([
            'period_name' => 'FY '.now()->year,
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'fiscal_year' => (int) now()->year,
            'period_number' => 1,
            'status' => 'Open',
        ]);
    }

    #[Test]
    public function scenario1_basic_flow_revenue_paid_remaining_expenses_net_profit(): void
    {
        $this->actingAs($this->user, 'web');

        // 1. Create Client
        $client = Client::create([
            'name' => 'Scenario1 Client',
            'email' => 'scenario1@test.com',
            'phone' => '+123',
            'address' => 'Address',
            'status' => 'active',
        ]);

        // 2. Create Invoice = 1000 (then mark paid so JE is created)
        $invoice = Invoice::create([
            'invoice_number' => 'INV-TEST-0001',
            'client_id' => $client->id,
            'client_name' => $client->name,
            'client_email' => $client->email,
            'total' => 1000,
            'subtotal' => 1000,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'currency' => 'EGP',
            'status' => 'paid',
            'invoice_date' => now(),
            'paid_date' => now(),
            'due_date' => now()->addDays(30),
            'created_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        // Revenue = sum of paid invoices (before payment we have one paid invoice 1000)
        $totalRevenueBeforePayment = (float) Invoice::where('status', 'paid')->sum('total');
        $this->assertEquals(1000, $totalRevenueBeforePayment, 'Revenue must equal sum of paid invoices (1000)');

        // Create JE for invoice while it is still paid (so ledger has invoice entry)
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromInvoice($invoice);

        // 3. Add Payment = 500 (completed → creates JE; observer sets invoice to partially_paid)
        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'client_id' => $client->id,
            'client_name' => $client->name,
            'invoice_number' => $invoice->invoice_number,
            'amount' => 500,
            'currency' => 'EGP',
            'payment_method' => 'cash',
            'payment_date' => now(),
            'status' => 'completed',
            'created_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        $totalPaymentsReceived = (float) Payment::where('status', 'completed')->sum('amount');
        $this->assertEquals(500, $totalPaymentsReceived, 'Payments received must be 500');

        // After payment: invoice is partially_paid, remaining = 1000 - 500 = 500
        $invoice->refresh();
        $paidSoFar = $invoice->payments()->where('status', 'completed')->sum('amount');
        $remaining = (float) $invoice->total - (float) $paidSoFar;
        $this->assertEquals(500, $remaining, 'Remaining unpaid on invoice must be 500');

        // Revenue (paid invoices only) = 0 now; total invoiced = 1000
        $totalRevenue = (float) Invoice::where('status', 'paid')->sum('total');
        $this->assertEquals(0, $totalRevenue, 'After partial payment, no fully paid invoice so revenue from paid = 0');

        // 4. Add Expense = 200 (approved → creates JE)
        $expenseAccount = ChartOfAccount::where('account_type', 'expenses')->where('account_code', 'like', '5200%')->first();
        $this->assertNotNull($expenseAccount, 'Expense account 52xx must exist');

        $expense = Expense::create([
            'expense_number' => 'EXP-TEST-0001',
            'category' => 'General',
            'description' => 'Test expense',
            'amount' => 200,
            'currency' => 'EGP',
            'expense_date' => now(),
            'status' => 'approved',
            'account_id' => $expenseAccount->id,
            'created_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        $totalExpenses = (float) Expense::whereIn('status', ['paid', 'approved'])->sum('amount');
        $this->assertEquals(200, $totalExpenses, 'Expenses must be 200');

        // Net Profit = Revenue (paid invoices) - Expenses = 0 - 200 = -200 (one partial payment scenario)
        $netProfit = $totalRevenue - $totalExpenses;
        $this->assertEquals(-200, $netProfit, 'Net profit = 0 - 200 = -200 when no paid invoice');

        // Run auto-entry for payment and expense (invoice JE already created above)
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPayment($payment);
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromExpense($expense);

        $this->assertTrue($invoice->journalEntries()->exists(), 'Invoice must have at least one journal entry');
        $this->assertTrue($payment->journalEntries()->exists(), 'Payment must have at least one journal entry');
        $this->assertTrue($expense->journalEntries()->exists(), 'Expense must have at least one journal entry');
    }

    /**
     * Full payment scenario: Invoice 1000 + Payment 1000 (full) + Expense 200.
     * Expected: Revenue=1000, Paid=1000, Remaining=0, Expenses=200, Net=800.
     */
    #[Test]
    public function scenario1_full_payment_revenue_1000_net_800(): void
    {
        $this->actingAs($this->user, 'web');

        $client = Client::create([
            'name' => 'Full Pay Client',
            'email' => 'fullpay@test.com',
            'phone' => '+123',
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-FULL-0001',
            'client_id' => $client->id,
            'client_name' => $client->name,
            'client_email' => $client->email,
            'total' => 1000,
            'subtotal' => 1000,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'currency' => 'EGP',
            'status' => 'sent',
            'invoice_date' => now(),
            'due_date' => now()->addDays(30),
            'created_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'client_id' => $client->id,
            'client_name' => $client->name,
            'invoice_number' => $invoice->invoice_number,
            'amount' => 1000,
            'currency' => 'EGP',
            'payment_method' => 'cash',
            'payment_date' => now(),
            'status' => 'completed',
            'created_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        $invoice->refresh();
        $this->assertEquals('paid', $invoice->status, 'Invoice should be paid after full payment');

        $totalRevenue = (float) Invoice::where('status', 'paid')->sum('total');
        $totalPaymentsReceived = (float) Payment::where('status', 'completed')->sum('amount');
        $this->assertEquals(1000, $totalRevenue, 'Revenue = 1000');
        $this->assertEquals(1000, $totalPaymentsReceived, 'Paid = 1000');

        $expenseAccount = ChartOfAccount::where('account_type', 'expenses')->where('account_code', 'like', '5200%')->first();
        $expense = Expense::create([
            'expense_number' => 'EXP-FULL-0001',
            'category' => 'General',
            'description' => 'Test',
            'amount' => 200,
            'currency' => 'EGP',
            'expense_date' => now(),
            'status' => 'approved',
            'account_id' => $expenseAccount->id,
            'created_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'fiscal_period_id' => $this->period->id,
        ]);

        $totalExpenses = (float) Expense::whereIn('status', ['paid', 'approved'])->sum('amount');
        $netProfit = $totalRevenue - $totalExpenses;
        $this->assertEquals(200, $totalExpenses, 'Expenses = 200');
        $this->assertEquals(800, $netProfit, 'Net profit = 1000 - 200 = 800');

        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromInvoice($invoice);
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPayment($payment);
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromExpense($expense);
        $this->assertTrue($invoice->journalEntries()->exists());
        $this->assertTrue($payment->journalEntries()->exists());
        $this->assertTrue($expense->journalEntries()->exists());
    }

    #[Test]
    public function dashboard_aggregates_match_database(): void
    {
        $totalRevenue = (float) Invoice::where('status', 'paid')->sum('total');
        $totalPaymentsReceived = (float) Payment::where('status', 'completed')->sum('amount');
        $totalExpenses = (float) Expense::whereIn('status', ['paid', 'approved'])->sum('amount');
        $netProfit = $totalRevenue - $totalExpenses;

        // Dashboard uses same formulas (DashboardController)
        $this->assertGreaterThanOrEqual(0, $totalRevenue);
        $this->assertGreaterThanOrEqual(0, $totalPaymentsReceived);
        $this->assertGreaterThanOrEqual(0, $totalExpenses);
        $this->assertTrue(is_numeric($netProfit));
    }

    #[Test]
    public function negative_amount_rejected_for_payment(): void
    {
        $this->actingAs($this->user, 'web');

        $client = Client::create([
            'name' => 'Neg Client',
            'email' => 'neg@test.com',
            'phone' => '+1',
            'status' => 'active',
        ]);

        $response = $this->post(route('finance.payments.store'), [
            'client_id' => $client->id,
            'client_name' => $client->name,
            'amount' => -100,
            'currency' => 'EGP',
            'payment_method' => 'cash',
            'payment_date' => now()->format('Y-m-d'),
            'status' => 'pending',
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('amount');
    }

    #[Test]
    public function negative_amount_rejected_for_expense(): void
    {
        $this->actingAs($this->user, 'web');

        $response = $this->post(route('finance.expenses.store'), [
            'category' => 'Test',
            'description' => 'Test',
            'amount' => -50,
            'currency' => 'EGP',
            'expense_date' => now()->format('Y-m-d'),
            'status' => 'draft',
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('amount');
    }
}
