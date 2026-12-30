<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Services\Finance\JournalEntryService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

class AccountPostingAttributesTest extends FinanceAuditTestCase
{
    private function account(string $code, string $type, array $extra = []): ChartOfAccount
    {
        return ChartOfAccount::create([
            'account_code' => $code,
            'account_name' => "حساب {$code}",
            'account_type' => $type,
            'is_active' => true,
        ] + $extra);
    }

    #[Test]
    public function new_accounts_get_safe_defaults_from_their_type(): void
    {
        $expense = $this->account('9001', 'expenses')->fresh();
        $asset = $this->account('9002', 'assets')->fresh();

        $this->assertSame(['optional', 'income_statement', true], [$expense->cost_center_policy, $expense->statement_impact, $expense->accepts_costs]);
        $this->assertSame(['optional', 'balance_sheet', false, 'operating', 'general'], [$asset->cost_center_policy, $asset->statement_impact, $asset->accepts_costs, $asset->activity_type, $asset->analysis_type]);
    }

    #[Test]
    public function generated_codes_continue_the_existing_series_and_never_repeat(): void
    {
        ChartOfAccount::query()->where('account_code', 'like', '2%')->forceDelete();
        $new = fn () => ChartOfAccount::create(['account_name' => 'خصوم', 'account_type' => 'liabilities'])->account_code;

        $this->assertSame('2000', $new());
        $this->account('2100', 'liabilities');
        $this->account('21005', 'liabilities');
        $this->assertSame(['2101', '2102'], [$new(), $new()]);

        $this->account('2999', 'liabilities');
        $this->assertSame(['20000', '20001'], [$new(), $new()]);
    }

    #[Test]
    public function changing_the_account_type_changes_the_normal_balance(): void
    {
        $account = $this->account('9005', 'assets', ['normal_balance' => 'Debit']);
        $account->update(['account_type' => 'liabilities']);

        $this->assertSame('Credit', $account->fresh()->normal_balance);
    }

    #[Test]
    public function cost_center_policy_is_enforced_when_a_line_is_saved(): void
    {
        $required = $this->account('9003', 'expenses', ['cost_center_policy' => 'required']);
        $forbidden = $this->account('9004', 'assets', ['cost_center_policy' => 'not_accepted']);
        $center = CostCenter::create(['code' => 'CC-1', 'name' => 'مركز']);
        $service = app(JournalEntryService::class);
        $entry = ['entry_date' => now()->toDateString(), 'description' => 'قيد', 'created_by' => auth()->id() ?? 1];
        $lines = [
            ['account_id' => $required->id, 'debit_amount' => 10, 'credit_amount' => 0],
            ['account_id' => $forbidden->id, 'debit_amount' => 0, 'credit_amount' => 10],
        ];

        try {
            $service->createEntry($entry, $lines);
            $this->fail('A required cost center was not enforced');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('9003', $e->getMessage());
        }

        // المركز الموروث يذهب للسطر الذي يقبله فقط
        $saved = $service->createEntry($entry, $lines, $center->id)->lines()->orderBy('id')->get();
        $this->assertSame([$center->id, null], $saved->pluck('cost_center_id')->all());

        $this->expectException(ValidationException::class);
        $saved[1]->update(['cost_center_id' => $center->id]);
    }

    #[Test]
    public function other_activity_needs_a_name_and_opening_balance_edits_move_the_current_balance(): void
    {
        $data = ['account_code' => '9801', 'account_name' => 'حساب نشاط', 'account_type' => 'assets', 'opening_balance' => 500, 'activity_type' => 'other'];
        $this->post('/finance/chart-of-accounts', $data)->assertSessionHasErrors('activity_type_other');
        $this->post('/finance/chart-of-accounts', $data + ['activity_type_other' => 'تأجير معدات'])->assertSessionHasNoErrors();

        $account = ChartOfAccount::where('account_code', '9801')->firstOrFail();
        $this->assertSame(['تأجير معدات', '500.00', '500.00'], [$account->activity_type_other, $account->opening_balance, $account->current_balance]);

        $account->update(['current_balance' => 650]); // حركات بـ150
        $this->put("/finance/chart-of-accounts/{$account->id}", ['parent_account_id' => null, 'opening_balance' => 800, 'activity_type' => 'operating'] + $data)->assertSessionHasNoErrors();
        $account->refresh();
        $this->assertSame([null, '800.00', '950.00'], [$account->activity_type_other, $account->opening_balance, $account->current_balance]);
    }
}
