<?php

namespace Tests\Feature\Finance;

use App\Models\Department;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** أخطاء ظهرت على السيرفر: كل اختبار يثبّت إصلاح واحد منها. */
class FinanceProductionBugsTest extends TestCase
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

    #[Test]
    public function manual_journal_entry_is_saved_with_its_creator(): void
    {
        // narration غير مرسلة: كانت ستسبب 500 أيضاً
        $this->post('/finance/journal-entries', [
            'entry_date' => now()->toDateString(), 'description' => 'قيد يدوي',
            'lines' => [
                ['account_id' => ChartOfAccount::where('account_code', '5200')->value('id'), 'debit_amount' => 10, 'credit_amount' => 0],
                ['account_id' => ChartOfAccount::where('account_code', '1100')->value('id'), 'debit_amount' => 0, 'credit_amount' => 10],
            ],
        ])->assertRedirect(route('finance.journal-entries.index'))->assertSessionHasNoErrors();

        $this->assertSame($this->admin->id, JournalEntry::where('description', 'قيد يدوي')->sole()->created_by);
    }

    #[Test]
    public function editing_an_expense_keeps_its_links_and_receipt(): void
    {
        $links = [
            'account_id' => ChartOfAccount::where('account_code', '5200')->value('id'),
            'bank_account_id' => BankAccount::create([
                'tenant_id' => $this->tenant, 'account_name' => 'الأهلي', 'bank_name' => 'NBE',
                'account_number' => '1', 'currency' => 'EGP', 'status' => 'active',
            ])->id,
            'project_id' => Project::create(['tenant_id' => $this->tenant, 'name' => 'برج', 'code' => 'PRJ-B-1', 'start_date' => now()])->id,
            'department_id' => Department::create(['tenant_id' => $this->tenant, 'name' => 'الإدارة', 'code' => 'ADM'])->id,
        ];
        $base = [
            'category' => 'operating', 'description' => 'مصروف', 'amount' => 50, 'currency' => 'EGP',
            'expense_date' => now()->toDateString(), 'status' => 'draft', 'payment_method' => 'bank_transfer',
        ];
        $expense = Expense::create($base + $links + [
            'tenant_id' => $this->tenant, 'created_by' => $this->admin->id, 'receipt_file' => 'receipts/a.pdf',
        ]);

        $this->get("/finance/expenses/{$expense->id}/edit")->assertOk()
            ->assertInertia(function (Assert $page) use ($links) {
                $page->component('Finance/Expenses/Edit', false)
                    ->has('accounts')->has('bankAccounts', 1)->has('projects', 1)->has('departments', 1);
                foreach ($links as $key => $id) {
                    $page->where("expense.{$key}", $id);
                }
            });

        // نفس ما ترسله صفحة التعديل دون اختيار ملف جديد
        $this->put("/finance/expenses/{$expense->id}", $links + $base + ['receipt_file' => null])
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame($links, array_map('intval', $expense->only(array_keys($links))));
        $this->assertSame('receipts/a.pdf', $expense->receipt_file);
    }

    #[Test]
    public function period_covers_its_last_day_at_any_time(): void
    {
        $this->travelTo(now()->endOfMonth()->setTime(15, 30));

        $this->assertNotNull(FiscalPeriod::getPeriodForDate(now()));
        $this->assertNotNull(FiscalPeriod::getCurrentPeriod());
        $this->assertNull(FiscalPeriod::getPeriodForDate(now()->addDay()));
    }
}
