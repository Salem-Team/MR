<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Custody;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/** الدفاتر تتبع المستند بعد تعديله أو رفضه، والاعتماد والحذف بصلاحيتهما. */
class LedgerSyncTest extends FinanceAuditTestCase
{
    private function balance(string $code): float
    {
        $lines = JournalEntryLine::whereHas('account', fn ($q) => $q->where('account_code', 'like', $code.'%'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return round((float) ($lines->sum('debit_amount') - $lines->sum('credit_amount')), 2);
    }

    private function expense(array $data = []): array
    {
        return array_merge([
            'category' => 'operating', 'description' => 'مصروف', 'amount' => 100, 'currency' => 'EGP',
            'expense_date' => now()->toDateString(), 'status' => 'approved', 'payment_method' => 'cash',
        ], $data);
    }

    private function payment(array $data = []): array
    {
        return array_merge([
            'client_name' => 'ع', 'amount' => 300, 'currency' => 'EGP', 'payment_method' => 'cash',
            'status' => 'completed', 'payment_date' => now()->toDateString(),
        ], $data);
    }

    private function staff(array $permissions): User
    {
        return User::createTrusted([
            'name' => 'محاسب', 'email' => uniqid('acc-', true).'@test.local', 'password' => bcrypt('x'), 'role' => 'employee',
            'status' => 'active', 'tenant_id' => $this->tenant, 'email_verified_at' => now(), 'permissions' => $permissions,
        ]);
    }

    #[Test]
    public function editing_paying_and_rejecting_an_expense_reaches_the_ledger(): void
    {
        $this->fundCash();
        $this->post(route('finance.expenses.store'), $this->expense())->assertSessionHasNoErrors();
        $expense = Expense::latest('id')->first();
        $this->assertSame(100.0, $this->balance('5200'));

        $this->put(route('finance.expenses.update', $expense), $this->expense(['amount' => 500]))->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance('5200'));

        // الدفع بعد الاعتماد لا يضيف قيداً
        $entries = JournalEntry::count();
        $this->put(route('finance.expenses.update', $expense), $this->expense(['amount' => 500, 'status' => 'paid']))->assertSessionHasNoErrors();
        $this->assertSame($entries, JournalEntry::count());

        $this->put(route('finance.expenses.update', $expense), $this->expense(['amount' => 500, 'status' => 'rejected']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('5200'));

        $this->put(route('finance.expenses.update', $expense), $this->expense(['amount' => 70]))->assertSessionHasNoErrors();
        $this->assertSame(70.0, $this->balance('5200'));
    }

    #[Test]
    public function expense_created_as_paid_is_posted_and_closed_period_saves_nothing(): void
    {
        $this->fundCash();
        $this->post(route('finance.expenses.store'), $this->expense(['status' => 'paid', 'amount' => 250]))->assertSessionHasNoErrors();
        $this->assertSame(250.0, $this->balance('5200'));

        $this->period->update(['status' => 'Closed']);
        $this->actingAs($this->accountant());
        $expense = Expense::latest('id')->first();
        $this->put(route('finance.expenses.update', $expense), $this->expense(['status' => 'paid', 'amount' => 900]))->assertSessionHasErrors();
        $this->put(route('finance.expenses.update', $expense), $this->expense(['status' => 'rejected', 'amount' => 250]))->assertSessionHasErrors();
        $this->assertSame('paid', $expense->fresh()->status);
        $this->assertSame(250.0, (float) $expense->fresh()->amount);
        $this->assertSame(250.0, $this->balance('5200'));
    }

    #[Test]
    public function payment_without_invoice_follows_its_status_and_amount(): void
    {
        $this->post(route('finance.payments.store'), $this->payment(['status' => 'pending']))->assertSessionHasNoErrors();
        $payment = Payment::latest('id')->first();
        $this->assertSame(0.0, $this->balance('4100'));

        $this->put(route('finance.payments.update', $payment), $this->payment())->assertSessionHasNoErrors();
        $this->assertSame(-300.0, $this->balance('4100'));

        $this->put(route('finance.payments.update', $payment), $this->payment(['amount' => 450]))->assertSessionHasNoErrors();
        $this->assertSame(-450.0, $this->balance('4100'));

        $this->put(route('finance.payments.update', $payment), $this->payment(['amount' => 450, 'status' => 'refunded']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('4100'));
    }

    #[Test]
    public function reversing_an_entry_posts_it_once(): void
    {
        $this->fundCash();
        $this->post(route('finance.expenses.store'), $this->expense());
        $entry = JournalEntry::where('reference_type', 'expense')->sole();
        // مستند ما زال قائماً يُلغى من مصدره؛ العكس من هنا لقيد بلا مستند
        \Illuminate\Support\Facades\DB::table('expenses')->delete();

        $this->post(route('finance.journal-entries.reverse', $entry), ['reason' => 'خطأ'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('5200'));
        $reversal = JournalEntry::where('reference_type', 'journal_entry_reversal')->sole();
        $this->assertSame(['posted', 'خطأ'], [$reversal->status, $reversal->narration]);

        $this->post(route('finance.journal-entries.reverse', $entry), ['reason' => 'مرة ثانية'])->assertSessionHasErrors('reverse');
        $this->post(route('finance.journal-entries.reverse', $reversal), ['reason' => 'عكس العكس'])->assertSessionHasErrors('reverse');
        $this->assertSame(0.0, $this->balance('5200'));
        $this->assertSame(2, JournalEntry::count());
    }

    #[Test]
    public function editing_an_approved_custody_amount_reaches_the_ledger_and_settlement_return(): void
    {
        $this->fundCash();
        $custody = Custody::create([
            'tenant_id' => $this->tenant, 'employee_id' => $this->admin->id, 'amount' => 1000,
            'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id,
        ]);
        $journal = app(\App\Services\Finance\JournalEntryService::class);
        $journal->postEntry($journal->createFromCustody($custody), $this->admin->id);
        $this->assertSame(1000.0, $this->balance('1300'));

        foreach ([1500, 600] as $amount) {
            $this->put(route('custodies.update', $custody), ['amount' => $amount, 'employee_id' => $this->admin->id, 'payment_method' => 'cash'])->assertSessionHasNoErrors();
            $this->assertSame((float) $amount, $this->balance('1300'));
        }
        $entries = JournalEntry::count();
        $this->put(route('custodies.update', $custody), ['amount' => 600, 'employee_id' => $this->admin->id, 'notes' => 'ملاحظة', 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame($entries, JournalEntry::count());

        $journal->postEntry($journal->createCustodyReturnEntry($custody->fresh()), $this->admin->id);
        $this->assertSame(0.0, $this->balance('1300'));
    }

    #[Test]
    public function approving_an_expense_needs_its_own_permission(): void
    {
        $this->fundCash();
        $base = ['finance.dashboard.view', 'finance.expenses.view', 'finance.expenses.create', 'finance.expenses.edit'];
        $approved = Expense::create($this->expense(['tenant_id' => $this->tenant]));

        $this->actingAs($this->staff($base), 'web');
        foreach (['approved', 'paid', 'rejected'] as $status) {
            $this->post(route('finance.expenses.store'), $this->expense(['status' => $status]))->assertSessionHasErrors('status');
        }
        $this->post(route('finance.expenses.store'), $this->expense(['status' => 'pending']))->assertSessionHasNoErrors();
        $pending = Expense::latest('id')->first();
        $this->put(route('finance.expenses.update', $pending), $this->expense())->assertSessionHasErrors('status');
        $this->put(route('finance.expenses.update', $approved), $this->expense(['amount' => 9000]))->assertSessionHasErrors('status');
        $this->put(route('finance.expenses.update', $approved), $this->expense(['status' => 'draft']))->assertSessionHasErrors('status');
        $this->assertSame(100.0, $this->balance('5200'));

        $this->actingAs($this->staff([...$base, 'finance.expenses.approve']), 'web');
        $this->put(route('finance.expenses.update', $pending), $this->expense())->assertSessionHasNoErrors();
        $this->assertSame(200.0, $this->balance('5200'));
    }

    #[Test]
    public function deleting_a_client_file_needs_the_delete_permission(): void
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'ع', 'phone' => '01000000000', 'status' => 'active']);
        $file = ClientFile::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'created_by' => $this->admin->id]);

        $view = ['finance.dashboard.view', 'finance.client_files.view'];
        $this->actingAs($this->staff($view), 'web');
        $this->deleteJson(route('finance.client-files.destroy', $file))->assertForbidden();
        $this->assertNotNull(ClientFile::find($file->id));

        $this->actingAs($this->staff([...$view, 'finance.client_files.delete']), 'web');
        $this->delete(route('finance.client-files.destroy', $file))->assertRedirect(route('finance.client-files.index'));
        $this->assertNull(ClientFile::find($file->id));
    }
}
