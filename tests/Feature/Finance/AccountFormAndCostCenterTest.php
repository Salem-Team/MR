<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Project;
use App\Services\Finance\ReportService;

class AccountFormAndCostCenterTest extends FinanceAuditTestCase
{
    public function test_opening_balance_shows_in_table_and_reports_on_create_and_edit(): void
    {
        $this->post(route('finance.chart-of-accounts.store'), [
            'account_code' => '1190', 'account_name' => 'صندوق تجربة', 'account_type' => 'assets', 'opening_balance' => 1000,
        ])->assertSessionHasNoErrors();
        $account = ChartOfAccount::where('account_code', '1190')->firstOrFail();
        $check = function (float $expected) use ($account) {
            $this->assertSame($expected, (float) $account->fresh()->current_balance);
            $reports = app(ReportService::class);
            $sheet = $reports->getBalanceSheet(null, now());
            $this->assertSame($expected, (float) $sheet['assets']['total']);
            $this->assertTrue($sheet['is_balanced']);
            $trial = $reports->getTrialBalance();
            $this->assertSame($expected, (float) collect($trial['accounts'])->firstWhere('account_code', '1190')['opening_balance']);
            $this->assertTrue($trial['is_balanced']);
            $this->assertSame($expected, (float) $reports->getGeneralLedger($account->id)['opening_balance']);
        };
        $check(1000.0);

        $this->put(route('finance.chart-of-accounts.update', $account), [
            'account_code' => '1190', 'account_name' => 'صندوق تجربة', 'account_type' => 'assets',
            'parent_account_id' => null, 'opening_balance' => 2500,
        ])->assertSessionHasNoErrors();
        $check(2500.0);
    }

    public function test_custom_activity_type_and_hidden_statement_impact(): void
    {
        $base = ['account_code' => '5990', 'account_name' => 'حساب نشاط', 'account_type' => 'expenses', 'parent_account_id' => null];
        $this->post(route('finance.chart-of-accounts.store'), $base + ['activity_type' => 'other', 'activity_type_other' => 'نشاط خيري'])
            ->assertSessionHasNoErrors();
        $account = ChartOfAccount::where('account_code', '5990')->firstOrFail();
        $this->assertSame(['other', 'نشاط خيري', 'income_statement'], [$account->activity_type, $account->activity_type_other, $account->statement_impact]);
        $this->followingRedirects()->get(route('finance.chart-of-accounts.edit', $account))
            ->assertInertia(fn ($page) => $page->where('detail.id', $account->id)
                ->where('accounts', fn ($rows) => collect($rows)->firstWhere('id', $account->id)['activity_type_other'] === 'نشاط خيري'));

        $account->update(['statement_impact' => 'equity_changes']);
        $this->put(route('finance.chart-of-accounts.update', $account), $base + ['activity_type' => 'operating', 'activity_type_other' => 'نشاط خيري'])
            ->assertSessionHasNoErrors();
        $account->refresh();
        $this->assertSame([null, 'equity_changes'], [$account->activity_type_other, $account->statement_impact]);
    }

    public function test_cost_center_lists_are_saved_and_survive_project_sync(): void
    {
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'برج', 'code' => 'PRJ-L-1', 'start_date' => now()]);
        CostCenter::syncForProject($project);
        $center = CostCenter::where('project_id', $project->id)->firstOrFail();

        $this->put(route('finance.cost-centers.update', $center), [
            'is_active' => true,
            'sub_statements' => [' مرحلة تأسيس السباكة ', '', null],
            'expense_types' => ['توريد وتركيب'],
            'spend_parties' => ['فاتورة', 'كشف أعمال'],
        ])->assertSessionHasNoErrors();
        CostCenter::syncForProject($project->fresh());

        $center->refresh();
        $this->assertSame(['مرحلة تأسيس السباكة'], $center->sub_statements);
        $this->assertSame(['توريد وتركيب'], $center->expense_types);
        $this->assertSame(['فاتورة', 'كشف أعمال'], $center->spend_parties);
        $this->get(route('finance.cost-centers.index'))
            ->assertInertia(fn ($page) => $page->has('centers.data.0.sub_statements'));
    }
}
