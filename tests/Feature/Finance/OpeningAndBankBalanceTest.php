<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Payment;
use App\Models\Supplier;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;

class OpeningAndBankBalanceTest extends FinanceAuditTestCase
{
    private function book(int $debit, int $credit, float $amount): void
    {
        $service = app(JournalEntryService::class);
        $entry = $service->createEntry([
            'tenant_id' => $this->tenant, 'entry_date' => now(), 'description' => 'قيد', 'entry_type' => 'Adjustment',
            'status' => 'draft', 'created_by' => $this->admin->id,
        ], [
            ['account_id' => $debit, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $credit, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
        ]);
        $service->postEntry($entry, $this->admin->id);
    }

    private function bank(float $opening = 0, ?int $accountId = null): BankAccount
    {
        $accountId ??= ChartOfAccount::create([
            'tenant_id' => $this->tenant, 'account_code' => '1150', 'account_name' => 'بنك', 'account_type' => 'assets',
            'normal_balance' => 'Debit', 'is_active' => true,
        ])->id;

        return BankAccount::create([
            'account_name' => 'جاري', 'bank_name' => 'بنك', 'account_number' => uniqid(), 'currency' => 'EGP',
            'status' => 'active', 'account_id' => $accountId, 'opening_balance' => $opening,
        ]);
    }

    public function test_opening_balances_reach_every_report(): void
    {
        $cash = ChartOfAccount::where('account_code', '1100')->firstOrFail();
        $equity = ChartOfAccount::where('account_code', '3100')->firstOrFail();
        $cash->update(['opening_balance' => 1000, 'current_balance' => 1000]);
        $equity->update(['opening_balance' => 1000, 'current_balance' => 1000]);
        $this->book($cash->id, ChartOfAccount::where('account_code', '4100')->value('id'), 200);
        $reports = app(ReportService::class);

        $trial = $reports->getTrialBalance(null, now()->startOfMonth(), now()->endOfMonth());
        $rows = collect($trial['accounts'])->keyBy('account_code');
        $this->assertEquals([1000, 200, 0, 1200], [$rows['1100']['opening_balance'], $rows['1100']['debit_balance'], $rows['1100']['credit_balance'], $rows['1100']['net_balance']]);
        $this->assertEquals(1000, $rows['3100']['net_balance']); // بلا حركة ويظهر
        $this->assertTrue($trial['is_balanced']);

        $ledger = $reports->getGeneralLedger($cash->id);
        $this->assertEquals([1000, 1200], [$ledger['opening_balance'], $ledger['closing_balance']]);

        $sheet = $reports->getBalanceSheet();
        $this->assertEquals([1200, 1200, true], [$sheet['assets']['total'], $sheet['total_liabilities_equity'], $sheet['is_balanced']]);

        $flow = $reports->getCashFlow(null, now()->startOfMonth(), now()->endOfMonth());
        $this->assertEquals([1000, 1200, 200], [$flow['opening_balance'], $flow['closing_balance'], $flow['operating_activities']['net']]);
    }

    public function test_one_sided_opening_shows_a_difference_line_and_does_not_block_closing_the_period(): void
    {
        ChartOfAccount::where('account_code', '1100')->firstOrFail()->update(['opening_balance' => 500]);

        // الطرف المقابل الناقص يظهر سطراً صريحاً في حقوق الملكية
        $this->assertContains('فرق الأرصدة الافتتاحية', collect(app(ReportService::class)->getBalanceSheet()['equity']['accounts'])->pluck('account_name')->all());
        $this->post(route('finance.fiscal-periods.close', $this->period))->assertSessionHasNoErrors();
        $this->assertTrue($this->period->fresh()->isClosed());
    }

    public function test_linked_bank_balance_follows_every_posted_movement(): void
    {
        $bank = $this->bank(1000);
        $balance = fn () => (float) $bank->fresh()->balance;
        $this->assertSame(1000.0, $balance());

        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
        $paid = $supplier->payments()->create([
            'tenant_id' => $this->tenant, 'amount' => 300, 'payment_date' => now(), 'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id, 'created_by' => $this->admin->id,
        ]);
        $this->assertSame(700.0, $balance());

        $received = Payment::create([
            'tenant_id' => $this->tenant, 'client_name' => 'عميل', 'amount' => 200, 'currency' => 'EGP', 'payment_date' => now(),
            'payment_method' => 'bank_transfer', 'status' => 'completed', 'bank_account_id' => $bank->id, 'created_by' => $this->admin->id,
        ]);
        $this->assertSame(900.0, $balance()); // مرة واحدة لا مرتين
        $received->update(['amount' => 250]);
        $this->assertSame(950.0, $balance());

        $paid->delete();
        $this->assertSame(1250.0, $balance());

        // افتتاحي الدليل يحل محل افتتاحي البنك ولا يُجمعان، والقيمة المكتوبة يدوياً لا تُعتمد
        $account = $bank->account;
        $account->update(['opening_balance' => 1000, 'current_balance' => (float) $account->current_balance + 1000]);
        $this->assertSame(1250.0, $balance());
        $bank->fresh()->update(['balance' => 5]);
        $this->assertSame(1250.0, $balance());
    }

    public function test_unlinked_and_shared_banks_keep_their_stored_balance_and_migration_resyncs(): void
    {
        $bank = $this->bank();
        $this->book($bank->account_id, ChartOfAccount::where('account_code', '4100')->value('id'), 400);
        BankAccount::whereKey($bank->id)->update(['balance' => 9]);
        $migration = require database_path('migrations/2026_12_27_100000_sync_linked_bank_balances_from_ledger.php');
        $migration->up();
        $migration->up();
        $this->assertSame(400.0, (float) $bank->fresh()->balance);

        $shared = $this->bank(50, $bank->account_id);
        $this->book($bank->account_id, ChartOfAccount::where('account_code', '4100')->value('id'), 100);
        $this->assertSame([400.0, 50.0], [(float) $bank->fresh()->balance, (float) $shared->fresh()->balance]);

        $loose = BankAccount::create(['account_name' => 'ح', 'bank_name' => 'ب', 'account_number' => '7', 'currency' => 'EGP', 'status' => 'active', 'opening_balance' => 70]);
        $loose->updateBalance(20, 'subtract');
        $this->assertSame(50.0, (float) $loose->fresh()->balance);
    }
}
