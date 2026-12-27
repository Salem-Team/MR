<?php

namespace Tests\Feature\Finance;

use App\Models\Custody;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** القيد التلقائي الفاشل يوقف العملية، والدفع غير النقدي يذهب لحساب البنك المختار. */
class LedgerSafetyTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->fundCash();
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

    private function bank(string $code): BankAccount
    {
        $account = ChartOfAccount::create([
            'tenant_id' => $this->tenant, 'account_code' => $code, 'account_name' => 'بنك '.$code, 'account_type' => 'assets',
            'normal_balance' => 'Debit', 'is_active' => true,
        ]);

        return BankAccount::create([
            'account_name' => 'بنك '.$code, 'bank_name' => 'ب', 'account_number' => $code, 'currency' => 'EGP',
            'status' => 'active', 'account_id' => $account->id,
        ]);
    }

    private function custodyRequest(array $extra = [])
    {
        return $this->post(route('custodies.store'), ['amount' => 100, 'employee_id' => $this->admin->id] + $extra + ['payment_method' => 'cash']);
    }

    private function creditedAccount(): int
    {
        return (int) JournalEntry::latest('id')->first()->lines->firstWhere('credit_amount', '>', 0)->account_id;
    }

    #[Test]
    public function a_missing_account_stops_the_document_instead_of_saving_it_without_an_entry(): void
    {
        ChartOfAccount::where('account_code', '5200')->delete();

        try {
            Expense::create([
                'tenant_id' => $this->tenant, 'expense_number' => 'E-1', 'description' => 'م', 'amount' => 50,
                'expense_date' => now(), 'status' => 'approved', 'category' => 'other', 'currency' => 'EGP',
                'created_by' => $this->admin->id,
            ]);
            $this->fail('expected a ledger error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ledger', $e->errors());
        }

        $this->assertSame(0, Expense::count());
    }

    #[Test]
    public function a_custody_is_rolled_back_when_its_entry_fails(): void
    {
        ChartOfAccount::where('account_code', '1300')->delete();

        $this->custodyRequest()->assertSessionHasErrors('ledger');

        $this->assertSame(0, Custody::count());
    }

    #[Test]
    public function a_company_without_any_chart_of_accounts_is_not_blocked(): void
    {
        ChartOfAccount::query()->withoutGlobalScopes()->delete();

        $this->custodyRequest()->assertSessionHasNoErrors();

        $this->assertSame(1, Custody::count());
    }

    #[Test]
    public function cash_goes_to_the_cash_account_and_a_transfer_to_the_chosen_bank(): void
    {
        $this->bank('1110');
        $second = $this->bank('1120');

        $this->custodyRequest(['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame((int) ChartOfAccount::where('account_code', '1100')->value('id'), $this->creditedAccount());

        $this->custodyRequest(['payment_method' => 'instapay', 'bank_account_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame((int) $second->account_id, $this->creditedAccount());

        $this->custodyRequest(['payment_method' => 'bank_transfer'])->assertSessionHasErrors('bank_account_id');
    }

    #[Test]
    public function the_only_bank_is_used_without_choosing_it(): void
    {
        $bank = $this->bank('1110');

        $this->custodyRequest(['payment_method' => 'bank_transfer'])->assertSessionHasNoErrors();

        $this->assertSame((int) $bank->account_id, $this->creditedAccount());
    }

    #[Test]
    public function an_approved_salary_without_a_bank_can_pick_one_when_paid(): void
    {
        $this->bank('1110');
        $second = $this->bank('1120');
        $salary = \App\Models\Salary::create([
            'tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 500, 'net_salary' => 500, 'status' => 'approved', 'payment_method' => 'bank_transfer',
        ]);
        $url = route('hr.salaries.mark-as-paid', $salary);

        $this->post($url)->assertSessionHasErrors('ledger');
        $this->assertSame('approved', $salary->fresh()->status);

        $this->post($url, ['bank_account_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame('paid', $salary->fresh()->status);
        $this->assertSame((int) $second->account_id, $this->creditedAccount());
    }

    #[Test]
    public function paying_a_zero_salary_is_not_blocked(): void
    {
        $salary = \App\Models\Salary::create([
            'tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 0, 'net_salary' => 0, 'status' => 'approved',
        ]);

        $this->post(route('hr.salaries.mark-as-paid', $salary), ['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $salary->fresh()->status);
    }
}
