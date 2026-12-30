<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** كشف حساب الموظف: للقراءة فقط، وأرقامه من نفس مصادر الرواتب. */
class EmployeeStatementController extends Controller
{
    public function show(Request $request, User $employee): Response
    {
        $viewer = $request->user();
        abort_unless($viewer->canSeeSalaryOf($employee), 403);
        if ((int) $viewer->id !== (int) $employee->id) {
            abort_if($viewer->shouldScopeQueriesToBranch() && (int) $employee->branch_id !== (int) $viewer->branch_id, 403);
            abort_if($viewer->tenant_id && $employee->tenant_id && (int) $viewer->tenant_id !== (int) $employee->tenant_id, 403);
        }
        $filters = $request->validate(['from' => 'nullable|date_format:Y-m', 'to' => 'nullable|date_format:Y-m']);
        // الشهر كرقم واحد (سنة*12+شهر) للمقارنة
        $index = fn (?string $ym, int $default) => $ym ? (int) substr($ym, 0, 4) * 12 + (int) substr($ym, 5) : $default;
        $from = $index($filters['from'] ?? null, 0);
        $to = $index($filters['to'] ?? null, PHP_INT_MAX);
        $inRange = fn (int $year, int $month) => $year * 12 + $month >= $from && $year * 12 + $month <= $to;

        $salaries = Salary::where('user_id', $employee->id)->orderByDesc('year')->orderByDesc('month')->get();
        $paid = $salaries->where('status', 'paid')->keyBy(fn ($s) => "{$s->year}-{$s->month}");

        $advances = SalaryAdvanceRequest::where('user_id', $employee->id)->latest('id')->get();
        // الإجماليات رصيد الموظف كله حتى اليوم، لا تتأثر بفلتر التاريخ
        $given = $advances->whereIn('status', ['disbursed', 'repaid']);
        $taken = round((float) $given->sum('amount'), 2);
        $outstanding = round((float) $given->sum('remaining_balance'), 2);

        $advanceRows = $advances->map(function (SalaryAdvanceRequest $a) {
            $date = $a->disbursement_date ?? $a->created_at;
            $isGiven = in_array($a->status, ['disbursed', 'repaid'], true);

            return [
                'id' => $a->id,
                'date' => $date?->format('Y-m-d'),
                'amount' => (float) $a->amount,
                'status' => $a->status,
                'reason' => $a->reason,
                'repaid' => $isGiven ? round((float) $a->amount - (float) $a->remaining_balance, 2) : 0,
                'remaining' => $isGiven ? (float) $a->remaining_balance : 0,
                'schedule' => $a->schedule(),
                'year' => $date?->year,
                'month' => $date?->month,
            ];
        })->filter(fn ($a) => $inRange($a['year'], $a['month'])
            || collect($a['schedule'])->contains(fn ($r) => $inRange($r['year'], $r['month'])))->values();

        $adjustments = SalaryAdjustmentRequest::where('user_id', $employee->id)
            ->orderByDesc('year')->orderByDesc('month')->latest('id')->get()
            ->filter(fn ($r) => $inRange($r->year, $r->month))
            ->map(function (SalaryAdjustmentRequest $r) use ($paid) {
                $key = $r->type === 'addition' ? 'adjustment_addition' : 'deduction_adjustment';

                return [
                    'id' => $r->id,
                    'type' => $r->type,
                    'amount' => (float) $r->amount,
                    'month' => $r->month,
                    'year' => $r->year,
                    'reason' => $r->reason,
                    'status' => $r->status,
                    'installment' => $r->group_id !== null,
                    'original' => $r->original_month ? "{$r->original_month}/{$r->original_year}" : null,
                    'applied' => $r->status === 'approved'
                        && collect($paid->get("{$r->year}-{$r->month}")?->breakdown ?? [])->contains('key', $key),
                ];
            })->values();

        $salaryRows = $salaries->filter(fn ($s) => $inRange($s->year, $s->month))->map(function (Salary $s) {
            $breakdown = $s->getBreakdown();

            return [
                'id' => $s->id,
                'month' => $s->month,
                'year' => $s->year,
                'income' => (float) $breakdown['_totals']['total_income'],
                'deductions' => (float) $breakdown['_totals']['total_deductions'],
                'advance' => (float) collect($s->breakdown ?? [])->whereIn('key', PayrollCalculationService::ADVANCE_KEYS)->sum('value'),
                'net' => (float) $s->net_salary,
                'status' => $s->status,
                'status_label' => $s->status_label,
                'payment_date' => $s->payment_date?->format('Y-m-d'),
            ];
        })->values();

        $sum = fn ($rows, string $column) => round((float) $rows->sum($column), 2);
        $approved = $adjustments->where('status', 'approved');

        return Inertia::render('HR/Employees/Statement', [
            'employee' => $employee->only(['id', 'name', 'employee_code']),
            'filters' => ['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null],
            'advances' => $advanceRows,
            'adjustments' => $adjustments,
            'salaries' => $salaryRows,
            'totals' => [
                'advances_taken' => $taken,
                'advances_repaid' => round($taken - $outstanding, 2),
                'advances_outstanding' => $outstanding,
                'additions' => $sum($approved->where('type', 'addition'), 'amount'),
                'deductions' => $sum($approved->where('type', 'deduction'), 'amount'),
                'deductions_applied' => $sum($approved->where('type', 'deduction')->where('applied', true), 'amount'),
                'net_paid' => $sum($salaryRows->where('status', 'paid'), 'net'),
            ],
        ]);
    }
}
