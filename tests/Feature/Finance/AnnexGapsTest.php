<?php

namespace Tests\Feature\Finance;

use App\Models\Custody;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\Finance\JournalEntryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** نواقص الملحق: إغلاق عهدة بلا مصروفات، إشعار المحاسب، طريقة الدفع، الاستعادة، الاستيراد. */
class AnnexGapsTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ChartOfAccount::where('account_code', '1100')->update(['opening_balance' => 50000]);
    }

    private function balance(string $code): float
    {
        $lines = JournalEntryLine::where('account_id', ChartOfAccount::where('account_code', $code)->value('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return round((float) $lines->sum('debit_amount') - (float) $lines->sum('credit_amount'), 2);
    }

    private function custody(): Custody
    {
        return Custody::create(['tenant_id' => $this->tenant, 'employee_id' => $this->admin->id, 'amount' => 1000, 'payment_method' => 'cash',
            'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id]);
    }

    private function restore(string $type, int $id): \Illuminate\Testing\TestResponse
    {
        return $this->post("/system/trash/{$type}/{$id}/restore");
    }

    private function upload(string $url, array $rows): \Illuminate\Testing\TestResponse
    {
        $csv = "\xEF\xBB\xBF".implode("\n", array_map(fn ($r) => implode(',', array_pad($r, count($rows[0]), '')), $rows));

        return $this->post($url, ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv)]);
    }

    public function test_custody_returned_in_full_can_be_closed_and_settled(): void
    {
        $custody = $this->custody();
        $journal = app(JournalEntryService::class);
        $journal->postEntry($journal->createFromCustody($custody), $this->admin->id);
        $this->assertSame([1000.0, -1000.0], [$this->balance('1300'), $this->balance('1100')]);

        $this->post(route('custodies.close', $custody))->assertSessionHasNoErrors();
        $this->post(route('custodies.settle', $custody))->assertSessionHasNoErrors();
        $second = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $second->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($second, 'web')->post(route('custodies.settle', $custody))->assertSessionHasNoErrors();

        $this->assertSame(Custody::STATUS_SETTLED, $custody->fresh()->status);
        $this->assertSame([0.0, 0.0], [$this->balance('1300'), $this->balance('1100')]);
    }

    public function test_accountant_role_is_told_of_approved_payroll_without_amounts(): void
    {
        $accountant = User::factory()->create(['role' => 'accountant', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $accountant->syncRoles([Role::where('slug', 'accountant')->value('id')]);
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 7531, 'net_salary' => 7531, 'status' => 'pending', 'processed_by' => $this->admin->id]);

        $this->post(route('hr.salaries.approve', $salary))->assertSessionHasNoErrors();

        $data = DB::table('notifications')->where('notifiable_id', $accountant->id)->pluck('data');
        $this->assertCount(1, $data);
        $this->assertStringNotContainsString('7,531', json_encode(json_decode($data[0]), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('salaries', $data[0]);
    }

    public function test_payment_method_shows_for_salary_custody_and_petty_cash(): void
    {
        $custody = $this->custody();
        $petty = PettyCash::create(['tenant_id' => $this->tenant, 'expense_date' => now(), 'description' => 'ن', 'amount' => 5, 'currency' => 'EGP', 'employee_name' => 'م', 'category' => 'other', 'payment_method' => 'bank_transfer', 'status' => 'pending', 'created_by' => $this->admin->id]);
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => 2026, 'month' => 1, 'base_salary' => 1, 'status' => 'pending', 'payment_method' => 'instapay', 'processed_by' => $this->admin->id]);
        $entry = fn (string $type, int $id, ?string $narration = null) => JournalEntry::create(['tenant_id' => $this->tenant, 'entry_number' => uniqid(), 'entry_date' => now(), 'description' => 'x', 'narration' => $narration,
            'reference_type' => $type, 'reference_id' => $id, 'entry_type' => 'Adjustment', 'status' => 'draft', 'created_by' => $this->admin->id, 'fiscal_period_id' => $this->period->id])->id;
        $ids = [$entry('salary', $salary->id), $entry('petty_cash', $petty->id), $entry(Custody::class, $custody->id), $entry(Custody::class, $custody->id, 'قيد تلقائي من تسوية العهدة')];

        $labels = JournalEntry::paymentMethodLabels($ids);

        $this->assertSame(['إنستاباي', 'تحويل بنكي', 'نقدي', 'على العهدة'], array_map(fn ($id) => $labels[$id], $ids));
        $this->get(route('finance.journal-entries.show', $ids[0]))->assertInertia(fn ($p) => $p->where('entry.payment_method_label', 'إنستاباي'));
    }

    public function test_deleted_invoice_is_restored_with_its_entry(): void
    {
        $invoice = Invoice::create(['tenant_id' => $this->tenant, 'client_name' => 'ع', 'invoice_date' => now(), 'due_date' => now(), 'currency' => 'EGP',
            'items' => [['description' => 'أ', 'quantity' => 1, 'rate' => 500, 'amount' => 500]], 'subtotal' => 500, 'tax_rate' => 0, 'tax_amount' => 0, 'total' => 500, 'status' => 'sent', 'created_by' => $this->admin->id]);
        $this->assertSame(500.0, $this->balance('1200'));
        $this->delete(route('finance.invoices.destroy', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('1200'));

        $this->restore('invoices', $invoice->id)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(500.0, $this->balance('1200'));

        // فترة مغلقة: لا يرجع المستند بلا قيد
        $this->delete(route('finance.invoices.destroy', $invoice));
        $this->period->update(['status' => 'Closed']);
        $this->restore('invoices', $invoice->id)->assertSessionHasErrors();
        $this->assertSoftDeleted($invoice);
    }

    public function test_custody_collection_is_restored_only_while_custody_is_open(): void
    {
        $custody = $this->custody();
        $this->post(route('finance.payments.store'), ['client_name' => 'ع', 'amount' => 300, 'currency' => 'EGP', 'payment_method' => 'custody',
            'custody_id' => $custody->id, 'status' => 'completed', 'payment_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->delete(route('finance.payments.destroy', $payment))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], [$this->balance('1300'), (float) $custody->fresh()->collected_amount]);

        $this->restore('payments', $payment->id)->assertSessionHasNoErrors();
        $this->assertSame([300.0, 300.0], [$this->balance('1300'), (float) $custody->fresh()->collected_amount]);

        $this->delete(route('finance.payments.destroy', $payment));
        $custody->fresh()->update(['status' => Custody::STATUS_CLOSED]);
        $this->restore('payments', $payment->id)->assertSessionHasErrors('error');
        $this->assertSoftDeleted($payment);
    }

    public function test_cheque_collection_is_redone_from_the_cheque_not_the_trash(): void
    {
        Cheque::create(['tenant_id' => $this->tenant, 'direction' => 'incoming', 'number' => 'CH-9', 'bank_name' => 'ب', 'amount' => 100, 'issue_date' => now(), 'due_date' => now(), 'status' => 'deposited', 'party_name' => 'ع']);
        $payment = Payment::create(['tenant_id' => $this->tenant, 'client_name' => 'ع', 'amount' => 100, 'currency' => 'EGP', 'status' => 'pending', 'payment_method' => 'cheque', 'reference_number' => 'CH-9', 'payment_date' => now()]);
        $payment->delete();
        $this->restore('payments', $payment->id)->assertSessionHasErrors('error');
        $this->assertSoftDeleted($payment);
    }

    public function test_other_documents_go_to_trash_and_back(): void
    {
        $budget = Budget::create(['tenant_id' => $this->tenant, 'type' => 'salaries', 'year' => 2026, 'amount' => 10]);
        $center = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'C1', 'name' => 'مركز', 'is_active' => true]);
        $expense = Expense::create(['tenant_id' => $this->tenant, 'category' => 'other', 'description' => 'م', 'amount' => 5, 'currency' => 'EGP', 'status' => 'pending', 'expense_date' => now()]);
        $petty = PettyCash::create(['tenant_id' => $this->tenant, 'expense_date' => now(), 'description' => 'ن', 'amount' => 5, 'currency' => 'EGP', 'employee_name' => 'م', 'category' => 'other', 'status' => 'pending', 'created_by' => $this->admin->id]);
        $custody = $this->custody();
        foreach (['budgets' => [$budget, 'finance.budgets.destroy'], 'cost-centers' => [$center, 'finance.cost-centers.destroy'], 'expenses' => [$expense, 'finance.expenses.destroy'],
            'petty-cash' => [$petty, 'finance.petty-cash.destroy'], 'custodies' => [$custody, 'custodies.destroy']] as $type => [$row, $route]) {
            $this->delete(route($route, $row))->assertSessionHasNoErrors();
            $this->assertSoftDeleted($row);
            $this->get("/system/trash?type={$type}")->assertInertia(fn ($p) => $p->has('rows.data', 1)->whereNot('rows.data.0.name', "#{$row->id}"));
            $this->restore($type, $row->id)->assertSessionHasNoErrors();
            $this->assertNotSoftDeleted($row);
        }
        $this->assertSame(0, JournalEntry::count());

        // المركز المحذوف لا يُختار، وكوده وموازنة نفس البند متاحان من جديد، فتُرفض استعادة القديم
        $budget->delete();
        $center->delete();
        $this->post(route('finance.cost-centers.store'), ['code' => 'C1', 'name' => 'جديد', 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('finance.budgets.store'), ['type' => 'salaries', 'year' => 2026, 'amount' => 20])->assertSessionHasNoErrors();
        $this->restore('cost-centers', $center->id)->assertSessionHasErrors('error');
        $this->restore('budgets', $budget->id)->assertSessionHasErrors('error');
    }

    public function test_expenses_import_pending_and_all_or_nothing(): void
    {
        $head = ['التاريخ', 'البيان', 'الفئة', 'المبلغ', 'طريقة الدفع', 'رقم الحساب', 'المشروع', 'مركز التكلفة', 'المورد', 'رقم الإيصال', 'ملاحظات'];
        $day = now()->format('d/m/Y');
        $url = route('finance.expenses.import');

        $this->upload($url, [$head, [$day, 'كهرباء', 'مصروفات إدارية', '1500.5', 'نقدي', '5200'], [$day, 'بلا مبلغ', '', '', 'نقدي']])->assertSessionHasErrors(['file' => 'الصف 3: المبلغ مطلوب']);
        $this->upload($url, [$head, [$day, 'x', '', '5', 'نقدي', '', 'مشروع مجهول']])->assertSessionHasErrors(['file' => 'الصف 2: المشروع «مشروع مجهول» غير موجود']);
        $this->assertSame(0, Expense::count());

        $this->upload($url, [$head, [$day, 'كهرباء', 'مصروفات إدارية', '1500.5', 'نقدي', '5200']])->assertSessionHasNoErrors();
        $row = Expense::sole();
        $this->assertSame(['pending', 'administrative', 'cash', 1500.5, now()->toDateString(), $this->period->id], [$row->status, $row->category, $row->payment_method, (float) $row->amount, $row->expense_date->toDateString(), $row->fiscal_period_id]);
        $this->assertSame(0, JournalEntry::count());
        $this->get(route('finance.expenses.import-template'))->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]), 'web');
        $this->upload($url, [$head, [$day, 'x', '', '5']]);
        $this->assertSame(1, Expense::withoutGlobalScopes()->count());
    }

    public function test_budgets_import_as_drafts_and_reject_duplicates(): void
    {
        $head = ['النوع', 'السنة', 'الربع', 'المشروع', 'رقم الحساب', 'المبلغ', 'سبب الانحراف'];
        $url = route('finance.budgets.import');
        $this->upload($url, [$head, ['الرواتب', '2026', '', '', '', '100'], ['بند مصروف', '2026', '2', '', '5200', '50']])->assertSessionHasNoErrors();
        $this->assertSame([2, 2], [Budget::count(), Budget::where('status', 'draft')->count()]);
        $this->upload($url, [$head, ['الرواتب', '2026', '', '', '', '70']])->assertSessionHasErrors('file');
        $this->assertSame(2, Budget::count());
        $this->get(route('finance.budgets.import-template'))->assertOk();
    }

    public function test_journal_entries_import_groups_rows_into_balanced_drafts(): void
    {
        $head = ['رقم القيد', 'التاريخ', 'البيان', 'رقم الحساب', 'مدين', 'دائن', 'مركز التكلفة', 'بيان السطر'];
        $day = now()->toDateString();
        $url = route('finance.journal-entries.import');
        $ok = [['1', $day, 'أ', '5200', '100'], ['1', '', '', '1100', '', '100'], ['2', $day, 'ب', '5200', '30'], ['2', $day, '', '1100', '', '30']];

        $this->upload($url, [$head, ...$ok, ['3', $day, 'غير متوازن', '5200', '9'], ['3', $day, '', '1100', '', '8']])->assertSessionHasErrors('file');
        $this->assertSame(0, JournalEntry::count());

        $this->upload($url, [$head, ...$ok])->assertSessionHasNoErrors();
        $this->assertSame([2, 2, 130.0], [JournalEntry::count(), JournalEntry::where('status', 'draft')->count(), (float) JournalEntry::sum('total_debit')]);
        $this->get(route('finance.journal-entries.import-template'))->assertOk();
    }
}
