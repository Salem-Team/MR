<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\BankAccount;
use App\Models\Finance\BankStatementLine;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Reconciliation;
use App\Services\Finance\JournalEntryService;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

class BankStatementMatchingTest extends FinanceAuditTestCase
{
    #[Test]
    public function imported_statement_is_matched_by_amount_and_date_and_by_hand(): void
    {
        $this->period(\Carbon\Carbon::parse('2026-03-01'), 'Open');
        $bankGl = ChartOfAccount::create(['account_code' => '9101', 'account_name' => 'بنك', 'account_type' => 'assets', 'is_active' => true]);
        $other = ChartOfAccount::create(['account_code' => '9102', 'account_name' => 'مقابل', 'account_type' => 'revenue', 'is_active' => true]);
        $bank = BankAccount::create(['account_name' => 'جاري', 'bank_name' => 'بنك', 'account_number' => '1', 'account_id' => $bankGl->id, 'balance' => 0]);
        $journal = app(JournalEntryService::class);
        foreach ([['2026-03-01', 500], ['2026-03-10', 500], ['2026-03-05', 70]] as [$date, $amount]) {
            $journal->postEntry($journal->createEntry(
                ['entry_date' => $date, 'description' => 'حركة '.$date, 'created_by' => $this->admin->id, 'status' => 'draft'],
                [['account_id' => $bankGl->id, 'debit_amount' => $amount, 'credit_amount' => 0], ['account_id' => $other->id, 'debit_amount' => 0, 'credit_amount' => $amount]],
            ), $this->admin->id);
        }
        $rec = Reconciliation::create([
            'reconciliation_type' => 'Bank', 'reconciliation_date' => '2026-03-31', 'entity_type' => BankAccount::class,
            'entity_id' => $bank->id, 'system_balance' => 0, 'actual_balance' => 0, 'difference' => 0, 'status' => 'Pending',
        ]);

        $csv = "date,description,reference,in,out\n2026-03-11,dep,r1,\"500\",\n02/03/2026,dep,r2,500,\n2026-03-20,fee,r3,,25\n";
        $this->post(route('finance.reconciliations.lines.import', $rec), ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])
            ->assertSessionHasNoErrors();
        $this->post(route('finance.reconciliations.auto-match', $rec))->assertSessionHasNoErrors();

        [$mar11, $mar02, $fee] = BankStatementLine::orderBy('id')->get()->all();
        $this->assertSame('2026-03-10', $mar11->movement->journalEntry->entry_date->toDateString());
        $this->assertSame('2026-03-01', $mar02->movement->journalEntry->entry_date->toDateString());
        $this->assertNull($fee->journal_entry_line_id);

        // 70 بالدفاتر و -25 بالكشف
        $this->get(route('finance.reconciliations.show', $rec))->assertInertia(fn (Assert $page) => $page
            ->where('statement.unmatched_statement', fn ($v) => (float) $v === -25.0)
            ->where('statement.unmatched_book', fn ($v) => (float) $v === 70.0)
            ->where('statement.difference', fn ($v) => (float) $v === -95.0));

        $taken = $mar11->journal_entry_line_id;
        $this->post(route('finance.reconciliations.lines.match', [$rec, $fee]), ['journal_entry_line_id' => $taken])
            ->assertSessionHasErrors('journal_entry_line_id');
        $this->post(route('finance.reconciliations.lines.unmatch', [$rec, $mar11]))->assertSessionHasNoErrors();
        $this->post(route('finance.reconciliations.lines.match', [$rec, $fee]), ['journal_entry_line_id' => $taken])->assertSessionHasNoErrors();
        $this->assertSame($taken, $fee->fresh()->journal_entry_line_id);
    }
}
