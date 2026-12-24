<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceOverviewService;
use App\Services\Finance\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    public function __construct(private FinanceOverviewService $overview) {}

    /** نظرة عامة على المالية والحسابات. */
    public function index(Request $request, ReportService $reports): InertiaResponse
    {
        $range = $this->range($request);
        $user = $request->user();
        $ledger = $this->overview->ledger($range);
        [$start, $end] = $this->overview->dates($range);
        unset($ledger['cash_flow']);

        return Inertia::render('Finance/Dashboard', [
            'range' => $range,
            'dates' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'ledger' => $ledger,
            'trend' => $this->overview->trend(),
            'receivables' => $this->overview->receivables(),
            'payables' => $reports->getAccountsPayableAging($end)['grand_total'],
            'actions' => $this->overview->actions($user),
            'modules' => $this->overview->modules($range, $user),
            'bankAccounts' => $user->can('finance.bank_accounts.view') ? $this->overview->bankAccounts() : null,
            'budgets' => $user->can('finance.budgets.view') ? array_slice($this->overview->budgets(), 0, 5) : null,
            'recentEntries' => $user->can('finance.journal_entries.view') ? $this->overview->recentEntries() : null,
            'fiscalPeriod' => $this->overview->fiscalPeriod(),
        ]);
    }

    /** نظرة عامة على التقارير المالية. */
    public function reports(Request $request): InertiaResponse
    {
        $range = $this->range($request);
        [$start, $end] = $this->overview->dates($range);
        $ledger = $this->overview->ledger($range);
        $cards = $this->overview->reportCards($range, $ledger, $request->user());
        unset($ledger['cash_flow']);

        return Inertia::render('Finance/Reports/Overview', [
            'range' => $range,
            'dates' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'ledger' => $ledger,
            'trend' => $this->overview->trend(),
            ...$cards,
        ]);
    }

    private function range(Request $request): string
    {
        abort_if($request->user()->isMoneyBlind(), 403);

        return $request->validate(['range' => ['nullable', Rule::in(array_keys(FinanceOverviewService::RANGES))]])['range'] ?? 'year';
    }
}
