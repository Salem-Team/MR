<?php

namespace Tests\Feature\Finance;

use App\Exports\GeneralLedgerExport;
use App\Models\Custody;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Project;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;
use PHPUnit\Framework\Attributes\Test;

class ReportClassificationTest extends FinanceAuditTestCase
{
    private function account(string $code, string $name, string $type, array $extra = []): int
    {
        return ChartOfAccount::create(['account_code' => $code, 'account_name' => $name, 'account_type' => $type,
            'normal_balance' => in_array($type, ['assets', 'expenses'], true) ? 'Debit' : 'Credit', 'is_active' => true, 'tenant_id' => $this->tenant] + $extra)->id;
    }

    private function code(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function book(int $debit, int $credit, float $amount, ?int $center = null, array $extra = []): JournalEntry
    {
        $service = app(JournalEntryService::class);
        $entry = $service->createEntry($extra + ['tenant_id' => $this->tenant, 'entry_date' => now()->toDateString(), 'description' => 'قيد',
            'status' => 'draft', 'fiscal_period_id' => $this->period->id, 'created_by' => $this->admin->id], [
                ['account_id' => $debit, 'debit_amount' => $amount, 'credit_amount' => 0, 'cost_center_id' => $center],
                ['account_id' => $credit, 'debit_amount' => 0, 'credit_amount' => $amount],
            ]);
        $service->postEntry($entry, $this->admin->id);

        return $entry->fresh();
    }

    #[Test]
    public function cash_flow_follows_the_activity_type_of_each_account(): void
    {
        $cash = $this->code('1100');
        $this->book($cash, $this->code('3100'), 1000);
        $this->book($cash, $this->account('2501', 'قرض طويل الأجل', 'liabilities'), 500);
        $this->book($this->account('1501', 'سيارات', 'assets', ['activity_type' => 'investing']), $cash, 300);
        $this->book($this->code('5200'), $this->code('2100'), 80); // آجل من مورد: لا نقدية ولا تمويل
        $this->book($this->account('5901', 'تسوية', 'expenses', ['activity_type' => 'other']), $cash, 20);
        $this->book($this->code('5200'), $this->account('1591', 'مجمع إهلاك الأصول الثابتة', 'assets'), 40);

        $flow = app(ReportService::class)->getCashFlow();

        $this->assertEquals(['loans' => 500, 'repayments' => 0, 'equity' => 1000, 'net' => 1500], $flow['financing_activities']);
        $this->assertEquals(['purchases' => 300, 'sales' => 0, 'net' => -300], $flow['investing_activities']);
        $this->assertEquals(-20, $flow['other_activities']['net']);
        $this->assertEquals(0, $flow['operating_activities']['net']);
        $this->assertEquals(1180, $flow['closing_balance']);
        $this->assertEquals(1180, $flow['net_change']);
    }

    #[Test]
    public function an_account_that_affects_equity_skips_net_income_and_the_sheet_stays_balanced(): void
    {
        $cash = $this->code('1100');
        $this->book($cash, $this->code('4100'), 1000);
        $this->book($cash, $this->account('4901', 'فروق إعادة تقييم', 'revenue', ['statement_impact' => 'equity_changes']), 200);
        $this->book($this->account('5902', 'خسائر سنوات سابقة', 'expenses', ['statement_impact' => 'equity_changes']), $cash, 50);

        $income = app(ReportService::class)->getIncomeStatement();
        $sheet = app(ReportService::class)->getBalanceSheet();

        $this->assertEquals([1000, 0], [$income['net_income'], $income['expenses']['total']]);
        $this->assertEquals(1000, $sheet['equity']['retained_earnings']);
        $this->assertEquals(['4901' => 200, '5902' => -50], collect($sheet['equity']['accounts'])->pluck('net_balance', 'account_code')->all());
        $this->assertEquals([1150, 1150], [$sheet['assets']['total'], $sheet['total_liabilities_equity']]);
        $this->assertTrue($sheet['is_balanced']);
    }

    #[Test]
    public function the_statement_choice_must_suit_the_account_type(): void
    {
        $send = fn (string $type, string $impact) => $this->call('POST', route('finance.chart-of-accounts.store'), [
            'account_name' => 'حساب', 'account_type' => $type, 'statement_impact' => $impact,
        ]);

        $send('assets', 'income_statement')->assertSessionHasErrors('statement_impact');
        $send('revenue', 'balance_sheet')->assertSessionHasErrors('statement_impact');
        $send('revenue', 'equity_changes')->assertSessionHasNoErrors();
    }

    #[Test]
    public function project_profitability_counts_custody_salaries_and_materials_once(): void
    {
        $this->fundCash();
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'برج', 'code' => 'PRJ-R-1', 'start_date' => now()]);
        $center = CostCenter::idForProject($project->id);
        $this->assertNotNull($center);
        $cash = $this->code('1100');
        $general = $this->code('5200');

        // المصروف العادي محسوب من جدوله، وقيده لا يُحسب ثانية
        $expense = Expense::withoutEvents(fn () => Expense::create(['tenant_id' => $this->tenant, 'project_id' => $project->id, 'expense_number' => 'E-1',
            'description' => 'م', 'category' => 'عام', 'amount' => 100, 'expense_date' => now()->toDateString(), 'status' => 'approved', 'created_by' => $this->admin->id]));
        $this->book($general, $cash, 100, $center, ['reference_type' => 'expense', 'reference_id' => $expense->id]);

        $this->book($general, $this->code('1300'), 30, $center, ['reference_type' => Custody::class, 'reference_id' => 1]);
        $this->book($this->code('5100'), $cash, 200, $center, ['reference_type' => 'salary', 'reference_id' => 1]);
        $this->book($general, $cash, 7, $center);
        $this->book($general, $cash, 999); // بلا مركز تكلفة
        $reversed = $this->book($this->code('5100'), $cash, 60, $center, ['reference_type' => 'salary', 'reference_id' => 2]);
        app(JournalEntryService::class)->reversePosted($reversed, $this->admin->id);

        $report = app(ReportService::class)->getProjectProfitability();

        $this->assertCount(1, $report['projects']);
        $row = $report['projects'][0];
        $this->assertEquals([100, 30, 200, 7, 337], [$row['direct_expenses'], $row['custody_expenses'], $row['salaries'], $row['other_costs'], $row['expenses']]);
        $this->assertEquals([-337, 337, 200], [$row['profit'], $report['total_expenses'], $report['total_salaries']]);
        $this->assertCount(1, app(ReportService::class)->getProjectProfitability(null, null, null, $project->id)['projects']);
    }

    #[Test]
    public function project_profitability_counts_collected_money_once_and_shows_the_budget(): void
    {
        $client = \App\Models\Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'created_by' => $this->admin->id]);
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'فيلا', 'code' => 'PRJ-R-2', 'start_date' => now(), 'client_id' => $client->id]);
        $invoice = fn (string $number, string $status) => \App\Models\Finance\Invoice::withoutEvents(fn () => \App\Models\Finance\Invoice::create([
            'tenant_id' => $this->tenant, 'project_id' => $project->id, 'invoice_number' => $number, 'client_name' => 'عميل', 'client_id' => $client->id,
            'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => $status, 'invoice_date' => now(), 'due_date' => now(), 'created_by' => $this->admin->id,
        ]));
        $pay = fn (\App\Models\Finance\Invoice $i, float $amount, string $number) => \App\Models\Finance\Payment::withoutEvents(fn () => \App\Models\Finance\Payment::create([
            'tenant_id' => $this->tenant, 'invoice_id' => $i->id, 'payment_number' => $number, 'client_name' => 'عميل', 'amount' => $amount,
            'currency' => 'EGP', 'payment_method' => 'cash', 'status' => 'completed', 'payment_date' => now(), 'created_by' => $this->admin->id,
        ]));
        $pay($invoice('I-1', 'sent'), 400, 'P-1');      // جزئي
        $pay($invoice('I-2', 'paid'), 1000, 'P-2');     // مدفوعة بدفعة: مرة واحدة
        $invoice('I-3', 'paid');                        // مدفوعة بلا دفعة مسجلة
        $file = \App\Models\ClientFile::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'created_by' => $this->admin->id]);
        $fileInvoice = \App\Models\ClientFileInvoice::create([
            'tenant_id' => $this->tenant, 'client_file_id' => $file->id, 'invoice_number' => 'CF-1', 'fees_total' => 500,
            'honorarium_total' => 0, 'grand_total' => 500, 'invoice_date' => now(), 'status' => 'sent', 'created_by' => $this->admin->id,
        ]);
        \App\Models\ClientFileInvoicePayment::create([
            'tenant_id' => $this->tenant, 'client_file_invoice_id' => $fileInvoice->id, 'client_file_id' => $file->id,
            'amount' => 500, 'payment_date' => now(), 'payment_method' => 'cash', 'created_by' => $this->admin->id,
        ]);
        Budget::create(['tenant_id' => $this->tenant, 'type' => 'project', 'year' => now()->year, 'project_id' => $project->id, 'amount' => 800]);
        $this->book($this->code('5200'), $this->code('1100'), 90, CostCenter::idForProject($project->id));

        $row = app(ReportService::class)->getProjectProfitability(null, null, null, $project->id)['projects'][0];

        $this->assertEquals([2900, 4], [$row['client_total'], $row['invoice_count']]);
        $this->assertEquals([800, 90], [$row['budget_amount'], $row['budget_actual']]);
    }

    #[Test]
    public function a_budget_on_a_parent_account_includes_its_children(): void
    {
        $child = $this->account('5201', 'إيجار', 'expenses', ['parent_account_id' => $this->code('5200')]);
        $this->book($child, $this->code('1100'), 70);

        $budget = new Budget(['type' => 'expense', 'year' => now()->year, 'account_id' => $this->code('5200'), 'amount' => 100]);

        $this->assertSame(70.0, $budget->actual());
    }

    #[Test]
    public function the_main_statements_have_a_pdf_layout_and_the_ledger_has_its_own_excel(): void
    {
        $cash = $this->code('1100');
        $this->book($cash, $this->code('4100'), 1234);
        $this->book($this->code('5200'), $cash, 234);
        $reports = app(ReportService::class);
        $ledger = $reports->getGeneralLedger($cash);

        foreach ([
            'trial-balance' => [$reports->getTrialBalance(null, now()->startOfMonth(), now()->endOfMonth()), '1,234.00'],
            'income-statement' => [$reports->getIncomeStatement(), '1,000.00'],
            'balance-sheet' => [$reports->getBalanceSheet(), '1,000.00'],
            'general-ledger' => [$ledger, '1,000.00'],
        ] as $type => [$data, $figure]) {
            $html = view('reports.finance-report-pdf', ['reportType' => $type, 'data' => $data])->render();
            $this->assertStringNotContainsString('لا توجد بيانات لهذا النوع', $html, $type);
            $this->assertStringContainsString($figure, $html, $type);
        }

        $rows = (new GeneralLedgerExport($ledger))->array();
        $this->assertEquals([1234, 234, 1000], array_slice(end($rows), 3));
    }
}
