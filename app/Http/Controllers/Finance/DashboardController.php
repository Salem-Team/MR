<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceOverviewService;
use App\Support\FinanceBranch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    public function __construct(private FinanceOverviewService $overview) {}

    /** نظرة عامة على المالية والحسابات. */
    public function index(Request $request): InertiaResponse
    {
        [$key, $range] = $this->range($request);
        $user = $request->user();
        $ledger = $this->overview->ledger($range);
        [$start, $end] = $this->overview->dates($range);
        unset($ledger['cash_flow']);

        return Inertia::render('Finance/Dashboard', [
            'range' => $key,
            'dates' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'ledger' => $ledger,
            'trend' => $this->overview->trend($range),
            'receivables' => $this->overview->receivables($end),
            'payables' => $this->overview->payablesTotal($end),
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
        [$key, $range] = $this->range($request);
        [$start, $end] = $this->overview->dates($range);
        $ledger = $this->overview->ledger($range);
        $cards = $this->overview->reportCards($range, $ledger, $request->user());
        unset($ledger['cash_flow']);

        return Inertia::render('Finance/Reports/Overview', [
            'range' => $key,
            'dates' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'ledger' => $ledger,
            'trend' => $this->overview->trend($range),
            ...$cards,
        ]);
    }

    /** @return array{0: string, 1: string|array{0: string, 1: string}} مفتاح الواجهة، ثم الفترة للخدمة */
    private function range(Request $request): array
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $this->overview->forBranch(FinanceBranch::current($request));

        $data = $request->validate([
            'range' => ['nullable', Rule::in(array_keys(FinanceOverviewService::RANGES))],
            'start_date' => ['nullable', 'date', 'required_with:end_date'],
            'end_date' => ['nullable', 'date', 'required_with:start_date', 'after_or_equal:start_date'],
        ]);
        if (! empty($data['start_date'])) {
            return ['custom', [$data['start_date'], $data['end_date']]];
        }
        $range = $data['range'] ?? 'year';

        return [$range, $range];
    }
}
