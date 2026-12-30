<?php

namespace App\Services\ErpBrain;

use App\Models\Custody;
use App\Models\Finance\Expense;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 — Employee Activity Analysis.
 * Tracks expenses, custody spending, and flags unusual behavior.
 */
class EmployeeActivityAnalyzer
{
    public function __construct(
        private SmartAlertService $alerts
    ) {}

    public function run(): array
    {
        $results = [
            'large_expenses' => $this->detectLargeExpenses(),
            'custody_totals' => $this->custodyTotalsByEmployee(),
            'unusual_activity' => $this->detectUnusualActivity(),
        ];

        return $results;
    }

    protected function detectLargeExpenses(): array
    {
        $threshold = (float) config('erp_brain.large_expense_threshold', 50000);
        $recent = now()->subDays(30);
        $large = Expense::where('expense_date', '>=', $recent)
            ->where('amount', '>=', $threshold)
            ->with('creator:id,name')
            ->orderByDesc('amount')
            ->limit(20)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'amount' => $e->amount,
                'expense_date' => $e->expense_date?->format('Y-m-d'),
                'created_by' => $e->creator?->name ?? $e->created_by,
            ])
            ->toArray();

        if (count($large) > 0) {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_INFO,
                SmartAlertService::CATEGORY_FINANCIAL,
                'مصروفات كبيرة مسجلة',
                count($large).' مصروف تجاوز الحد ('.$threshold.') خلال آخر 30 يومًا.',
                'EmployeeActivityAnalyzer',
                ['items' => $large],
                url('/finance/expenses')
            );
        }

        return ['threshold' => $threshold, 'count' => count($large), 'items' => $large];
    }

    protected function custodyTotalsByEmployee(): array
    {
        $totals = Custody::query()
            ->select('employee_id', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total_amount'))
            ->where('status', 'approved')
            ->groupBy('employee_id')
            ->orderByDesc('total_amount')
            ->limit(10)
            ->with('employee:id,name')
            ->get()
            ->map(fn ($c) => [
                'employee_id' => $c->employee_id,
                'employee_name' => $c->employee?->name ?? 'N/A',
                'custody_count' => $c->count,
                'total_amount' => (float) $c->total_amount,
            ])
            ->toArray();

        return ['by_employee' => $totals];
    }

    protected function detectUnusualActivity(): array
    {
        // Simple heuristic: many expenses in one day from same user
        $recent = now()->subDays(7);
        $grouped = Expense::where('created_at', '>=', $recent)
            ->select('created_by', DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('created_by', DB::raw('DATE(created_at)'))
            ->havingRaw('COUNT(*) > 10')
            ->get();

        $unusual = $grouped->map(fn ($r) => [
            'user_id' => $r->created_by,
            'day' => $r->day,
            'expense_count' => $r->cnt,
        ])->toArray();

        return ['unusual_count' => count($unusual), 'items' => $unusual];
    }
}
