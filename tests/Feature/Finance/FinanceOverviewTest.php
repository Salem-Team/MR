<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FinanceOverviewTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $tenant, 'period_name' => 'السنة', 'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
    }

    private function entry(string $debit, string $credit, float $amount, bool $post): void
    {
        $id = fn (string $code) => ChartOfAccount::where('account_code', $code)->value('id');
        $service = app(JournalEntryService::class);
        $entry = $service->createEntry(
            ['entry_date' => now(), 'description' => 'قيد', 'status' => 'draft', 'created_by' => $this->admin->id],
            [
                ['account_id' => $id($debit), 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
                ['account_id' => $id($credit), 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
            ],
        );
        if ($post) {
            $service->postEntry($entry, $this->admin->id);
        }
    }

    #[Test]
    public function both_overviews_show_posted_ledger_figures_only(): void
    {
        $this->entry('1100', '4100', 1000, true);
        $this->entry('5200', '1100', 300, true);
        $this->entry('1100', '5200', 50, true); // ردّ مصروف: يُطرح ولا يُجمع
        $this->entry('1100', '4100', 9999, false);

        foreach (['/finance' => 'Finance/Dashboard', '/finance/reports' => 'Finance/Reports/Overview'] as $url => $component) {
            $this->get($url.'?range=month')->assertOk()->assertInertia(fn (Assert $p) => $p
                ->component($component)
                ->where('ledger.revenue.value', fn ($v) => (float) $v === 1000.0)
                ->where('ledger.expenses.value', fn ($v) => (float) $v === 250.0)
                ->where('ledger.net.value', fn ($v) => (float) $v === 750.0)
                ->where('trend.11.expenses', fn ($v) => (float) $v === 250.0)
                ->where('trend.11.revenue', fn ($v) => (float) $v === 1000.0));
        }
    }

    #[Test]
    public function bank_accounts_keep_their_own_currency(): void
    {
        foreach (['EGP' => 100, 'USD' => 50] as $currency => $balance) {
            BankAccount::create(['account_name' => $currency, 'bank_name' => 'بنك', 'account_number' => $currency, 'currency' => $currency, 'balance' => $balance, 'opening_balance' => 0, 'status' => 'active', 'created_by' => $this->admin->id]);
        }

        $this->get('/finance')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('bankAccounts', fn ($a) => collect($a)->pluck('balance', 'currency')->map(fn ($b) => (int) $b)->all() == ['EGP' => 100, 'USD' => 50]));
    }

    #[Test]
    public function receivable_aging_uses_days_late_and_completed_payments_only(): void
    {
        $client = Client::create(['name' => 'عميل', 'status' => 'active']);
        $invoice = Invoice::create([
            'invoice_number' => 'INV-OV-1', 'client_id' => $client->id, 'client_name' => $client->name, 'items' => [], 'subtotal' => 1000, 'tax_rate' => 0, 'tax_amount' => 0,
            'total' => 1000, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => now()->subDays(80), 'due_date' => now()->subDays(45), 'created_by' => $this->admin->id,
        ]);
        foreach (['completed' => 200, 'pending' => 500] as $status => $amount) {
            Payment::withoutEvents(fn () => Payment::forceCreate([
                'tenant_id' => $this->admin->tenant_id,
                'payment_number' => 'P-'.$status, 'invoice_id' => $invoice->id, 'client_id' => $client->id, 'client_name' => $client->name, 'amount' => $amount, 'currency' => 'EGP',
                'payment_method' => 'cash', 'status' => $status, 'payment_date' => now(), 'created_by' => $this->admin->id,
            ]));
        }

        $totals = app(ReportService::class)->getAccountsReceivableAging(now())['totals'];

        $this->assertEquals(800, $totals['31_60']);
        $this->assertEquals(0, $totals['current']);
    }

    #[Test]
    public function overview_hides_sections_the_user_may_not_open(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'status' => 'active', 'tenant_id' => $this->admin->tenant_id]);
        $role = Role::create(['name' => 'لوحة فقط', 'slug' => 'overview-only', 'tenant_id' => $this->admin->tenant_id]);
        $role->permissions()->sync(\App\Models\Permission::where('slug', 'finance.dashboard.view')->pluck('id'));
        $user->syncRoles([$role->id]);
        Cache::flush();

        $this->actingAs($user->fresh(), 'web');
        $this->get('/finance')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('bankAccounts', null)->where('recentEntries', null)->where('modules', [])->where('actions', []));
        $this->assertNotSame(200, $this->get('/finance/reports')->status());
    }
}
