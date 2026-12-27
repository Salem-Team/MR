<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Voucher;
use App\Models\Supplier;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\InventoryPostingService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExpenseSupplierPayableTest extends TestCase
{
    private int $tenant;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->fundCash();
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
        $this->supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
    }

    private function data(array $extra = []): array
    {
        return $extra + [
            'category' => 'operating', 'description' => 'مصروف', 'amount' => 100, 'currency' => 'EGP',
            'expense_date' => now()->toDateString(), 'status' => 'approved', 'supplier_id' => $this->supplier->id,
        ];
    }

    /** رصيد (مدين − دائن) بكود الحساب من كل القيود المرحّلة. */
    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::query()
            ->where('account_id', ChartOfAccount::where('account_code', $code)->value('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->get()->sum(fn ($l) => $l->debit_amount - $l->credit_amount), 2);
    }

    /** المستحق للمورد، مع التأكد أن كل قيد متوازن. */
    private function payable(): float
    {
        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertEquals($entry->lines->sum('debit_amount'), $entry->lines->sum('credit_amount'), "قيد {$entry->entry_number}");
        }

        return (float) (app(InventoryPostingService::class)->supplierBalances(now()->addYears(50))[$this->supplier->id] ?? 0);
    }

    #[Test]
    public function a_supplier_expense_is_a_payable_until_paid(): void
    {
        $this->post(route('finance.expenses.store'), $this->data())->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertSame([100.0, -100.0, 0.0], [$this->payable(), $this->balance('2100'), $this->balance('1100')]);
        $this->assertSame(0, Voucher::count());
        $this->assertEquals(100, app(InventoryPostingService::class)->payableAging(now())['grand_total']);

        // تعديل المبلغ ثم حفظ بلا تغيير: لا تكرار
        $url = route('finance.expenses.update', $expense);
        $this->put($url, $this->data(['amount' => 150]))->assertSessionHasNoErrors();
        $entries = JournalEntry::count();
        $this->put($url, $this->data(['amount' => 150, 'notes' => 'ملاحظة']))->assertSessionHasNoErrors();
        $this->assertSame([$entries, 150.0], [JournalEntry::count(), $this->payable()]);

        $this->put($url, $this->data(['amount' => 150, 'status' => 'paid']))->assertSessionHasErrors('payment_method');
        $this->put($url, $this->data(['amount' => 150, 'status' => 'paid', 'payment_method' => 'cash']))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, -150.0], [$this->payable(), $this->balance('2100'), $this->balance('1100')]);
        $this->assertSame(150.0, $this->balance('5200'));
    }

    #[Test]
    public function rejecting_or_reopening_leaves_no_orphan_entries(): void
    {
        $this->post(route('finance.expenses.store'), $this->data(['status' => 'paid', 'payment_method' => 'cash']))->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertSame([0.0, -100.0], [$this->payable(), $this->balance('1100')]);

        $expense->update(['status' => 'approved']);
        $this->assertSame([100.0, 0.0], [$this->payable(), $this->balance('1100')]);
        $this->assertNull($expense->fresh()->paid_at);

        $expense->update(['status' => 'rejected']);
        $this->assertSame([0.0, 0.0, 0.0], [$this->payable(), $this->balance('1100'), $this->balance('5200')]);
    }

    #[Test]
    public function an_expense_without_a_supplier_credits_cash_as_before(): void
    {
        $this->post(route('finance.expenses.store'), $this->data(['supplier_id' => null]))->assertSessionHasErrors('payment_method');
        $this->post(route('finance.expenses.store'), $this->data(['supplier_id' => null, 'payment_method' => 'cash']))->assertSessionHasNoErrors();

        $this->assertSame([-100.0, 0.0, 1], [$this->balance('1100'), $this->balance('2100'), Voucher::count()]);
    }
}
