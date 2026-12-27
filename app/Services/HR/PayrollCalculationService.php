<?php

namespace App\Services\HR;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\PayrollSchema;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use Carbon\Carbon;

class PayrollCalculationService
{
    public const BREAKDOWN_KEYS = [
        'base_salary' => ['label' => 'الراتب الأساسي', 'type' => 'income'],
        'bonuses' => ['label' => 'المكافآت', 'type' => 'income'],
        'transport_allowance' => ['label' => 'بدل نقل', 'type' => 'income'],
        'overtime' => ['label' => 'ساعات إضافية', 'type' => 'income'],
        'deduction_late' => ['label' => 'خصم تأخير', 'type' => 'deduction'],
        'deduction_advance' => ['label' => 'خصم سلف', 'type' => 'deduction'],
        'deduction_leave' => ['label' => 'خصم إجازة', 'type' => 'deduction'],
        'deduction_misconduct' => ['label' => 'خصم سوء سلوك', 'type' => 'deduction'],
        'deduction_other' => ['label' => 'خصومات أخرى', 'type' => 'deduction'],
    ];

    /**
     * @return list<string>
     */
    protected function schemaKeys(): array
    {
        return [
            'late_deduction_type',
            'late_deduction_value',
            'late_grace_minutes',
            'late_strict_mode',
            'transport_allowance_default',
            'misconduct_deduction_default',
            'leave_deduction_daily_ratio',
            'bonus_default',
            'incentive_items',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptySchemaDefaults(): array
    {
        return [
            'late_deduction_type' => 'per_occurrence',
            'late_deduction_value' => 0,
            'late_grace_minutes' => 0,
            'late_strict_mode' => false,
            'transport_allowance_default' => 0,
            'misconduct_deduction_default' => 0,
            'leave_deduction_daily_ratio' => round(1 / max(1, (int) \App\Models\ModuleSetting::get('hr.salary_day_divisor', 30)), 4),
            'bonus_default' => 0,
            'incentive_items' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveConfigForUser(User $user): array
    {
        $defaults = $this->emptySchemaDefaults();
        $keys = $this->schemaKeys();
        $fallback = PayrollSchema::defaultTemplate();
        $baseRow = $fallback ? array_merge($defaults, $fallback->only($keys)) : $defaults;
        $custom = $this->normalizeCustomJson($user->payroll_custom_json);

        if (($user->payroll_mode ?? 'schema') === 'custom') {
            return $this->mergePayrollRow($baseRow, $custom);
        }

        if ($user->payroll_schema_id) {
            $picked = PayrollSchema::find($user->payroll_schema_id);
            if ($picked) {
                $baseRow = array_merge($defaults, $picked->only($keys));
            }
        }

        return $this->mergePayrollRow($baseRow, $custom);
    }

    /**
     * @param  array<string, mixed>  $baseRow
     * @param  array<string, mixed>  $custom
     * @return array<string, mixed>
     */
    protected function mergePayrollRow(array $baseRow, array $custom): array
    {
        $customIncentives = isset($custom['incentive_items']) && is_array($custom['incentive_items'])
            ? $custom['incentive_items']
            : null;
        $merged = array_merge($baseRow, $custom);
        if ($customIncentives !== null && $customIncentives !== []) {
            $schemaItems = is_array($baseRow['incentive_items'] ?? null) ? $baseRow['incentive_items'] : [];
            $merged['incentive_items'] = array_values(array_merge($schemaItems, $customIncentives));
        } elseif (! is_array($merged['incentive_items'] ?? null)) {
            $merged['incentive_items'] = [];
        }

        return $merged;
    }

    /**
     * @param  mixed  $json
     * @return array<string, mixed>
     */
    public function normalizeCustomJson($json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        if (is_string($json)) {
            $decoded = json_decode($json, true);
            $json = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($json)) {
            return [];
        }
        $out = [];
        foreach ([
            'late_deduction_type',
            'late_deduction_value',
            'late_grace_minutes',
            'late_strict_mode',
            'transport_allowance_default',
            'misconduct_deduction_default',
            'leave_deduction_daily_ratio',
            'bonus_default',
        ] as $k) {
            if (array_key_exists($k, $json) && $json[$k] !== null && $json[$k] !== '') {
                $out[$k] = $json[$k];
            }
        }
        if (! empty($json['incentive_items']) && is_array($json['incentive_items'])) {
            $items = [];
            foreach ($json['incentive_items'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $label = trim((string) ($row['label'] ?? ''));
                $amount = (float) ($row['amount'] ?? 0);
                if ($label !== '' && $amount != 0) {
                    $items[] = ['label' => $label, 'amount' => $amount];
                }
            }
            if ($items !== []) {
                $out['incentive_items'] = $items;
            }
        }

        return $out;
    }

    public function getSchema(): ?PayrollSchema
    {
        return PayrollSchema::defaultTemplate();
    }

    /**
     * Calculate payroll breakdown for a user for a given month.
     * Uses: base salary (user or existing salary), bonuses/overtime from salary record,
     * schema for transport, late, leave, misconduct; attendance for late; leave for unpaid days; advances for deductions.
     */
    public function calculateForUser(int $userId, int $year, int $month, ?float $overrideBaseSalary = null, ?float $overrideBonuses = null, ?float $overrideOvertime = null, ?float $overrideMisconduct = null): array
    {
        $user = User::find($userId);
        if (! $user) {
            return $this->emptyBreakdown();
        }

        $config = $this->resolveConfigForUser($user);
        $firstDay = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $lastDay = $firstDay->copy()->endOfMonth();

        $baseSalary = $overrideBaseSalary ?? (float) ($user->salary ?? 0);
        $existing = Salary::where('user_id', $userId)->where('year', $year)->where('month', $month)->first();
        $schemaBonus = (float) ($config['bonus_default'] ?? 0);
        if ($existing) {
            if ($overrideBaseSalary === null) {
                $baseSalary = (float) $existing->base_salary;
            }
            // المحفوظ يشمل المكافأة الافتراضية فلا تُضاف مرة ثانية
            $bonuses = $overrideBonuses ?? (float) $existing->bonuses;
            $overtime = $overrideOvertime ?? (float) $existing->overtime;
        } else {
            // shortcut: قيمة 0 من الفورم تعني "استخدم الافتراضي"
            $bonuses = $overrideBonuses ?: $schemaBonus;
            $overtime = $overrideOvertime ?? 0;
        }

        // الحوافز بنود مستقلة في breakdown، لا تدخل في bonuses
        $incentiveSum = $this->sumIncentiveItems($config['incentive_items'] ?? []);

        $transportAllowance = (float) ($config['transport_allowance_default'] ?? 0);
        $deductionLate = $this->calculateLateDeduction($userId, $year, $month, $config);
        $deductionAdvance = $this->calculateAdvanceDeduction($userId, $year, $month);
        $deductionLeave = $this->calculateLeaveDeduction($userId, $year, $month, $baseSalary, $config);
        $deductionMisconduct = $overrideMisconduct ?? (float) ($config['misconduct_deduction_default'] ?? 0);
        $deductionOther = $existing ? $this->manualDeductions($existing) : 0;

        $totalIncome = $baseSalary + $bonuses + $transportAllowance + $overtime + $incentiveSum;
        $totalDeductions = $deductionLate + $deductionAdvance + $deductionLeave + $deductionMisconduct + $deductionOther;
        $netSalary = max(0, $totalIncome - $totalDeductions);

        // Store only items not already on salary model (base_salary, bonuses, overtime, deductions)
        $breakdownArray = $this->buildBreakdownArray([
            'transport_allowance' => $transportAllowance,
            'deduction_late' => $deductionLate,
            'deduction_advance' => $deductionAdvance,
            'deduction_leave' => $deductionLeave,
            'deduction_misconduct' => $deductionMisconduct,
            'deduction_other' => $deductionOther,
        ]);
        $breakdownArray = array_merge($breakdownArray, $this->incentiveBreakdownEntries($config['incentive_items'] ?? []));

        $fullDetails = $this->buildFullBreakdownDetails([
            'base_salary' => $baseSalary,
            'bonuses' => $bonuses,
            'transport_allowance' => $transportAllowance,
            'overtime' => $overtime,
            'deduction_late' => $deductionLate,
            'deduction_advance' => $deductionAdvance,
            'deduction_leave' => $deductionLeave,
            'deduction_misconduct' => $deductionMisconduct,
            'deduction_other' => $deductionOther,
        ], $netSalary);

        return [
            'base_salary' => $baseSalary,
            'bonuses' => $bonuses,
            'transport_allowance' => $transportAllowance,
            'overtime' => $overtime,
            'deduction_late' => $deductionLate,
            'deduction_advance' => $deductionAdvance,
            'deduction_leave' => $deductionLeave,
            'deduction_misconduct' => $deductionMisconduct,
            'deduction_other' => $deductionOther,
            'total_income' => $totalIncome,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
            'breakdown' => $breakdownArray,
            'breakdown_details' => $fullDetails,
        ];
    }

    /** الخصومات اليدوية فقط من راتب محفوظ: المحسوبة (تأخير/سلف/إجازة/سلوك) يعاد حسابها من مصدرها. */
    protected function manualDeductions(Salary $salary): float
    {
        $computed = [];
        foreach (['deduction_late', 'deduction_advance', 'deduction_leave', 'deduction_misconduct'] as $key) {
            // الفورم يحفظ الاسم العربي مكان المفتاح
            array_push($computed, $key, self::BREAKDOWN_KEYS[$key]['label']);
        }
        $items = collect($salary->breakdown ?? [])->where('type', 'deduction');
        $lumpSum = max(0, (float) $salary->deductions - (float) $items->sum('value'));

        return round($lumpSum + (float) $items->whereNotIn('key', $computed)->sum('value'), 2);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function sumIncentiveItems(mixed $items): float
    {
        if (! is_array($items)) {
            return 0;
        }
        $sum = 0;
        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sum += (float) ($row['amount'] ?? 0);
        }

        return round($sum, 2);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{key: string, label: string, value: float, type: string}>
     */
    protected function incentiveBreakdownEntries(array $items): array
    {
        $out = [];
        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $amount = (float) ($row['amount'] ?? 0);
            if ($label === '' || $amount == 0) {
                continue;
            }
            $out[] = [
                'key' => 'incentive_custom',
                'label' => $label,
                'value' => $amount,
                'type' => 'income',
            ];
        }

        return $out;
    }

    /**
     * Late deduction from attendance (per occurrence or per minute from schema)
     *
     * @param  array<string, mixed>  $config
     */
    protected function calculateLateDeduction(int $userId, int $year, int $month, array $config): float
    {
        if ((float) ($config['late_deduction_value'] ?? 0) <= 0) {
            return 0;
        }

        $attendances = Attendance::where('user_id', $userId)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->where('is_late', true)
            ->get();

        if ($attendances->isEmpty()) {
            return 0;
        }

        $value = (float) ($config['late_deduction_value'] ?? 0);
        $strictMode = (bool) ($config['late_strict_mode'] ?? false);
        $graceMinutes = max(0, (int) ($config['late_grace_minutes'] ?? 0));
        if ($strictMode) {
            $graceMinutes = 0;
        }

        $effectiveLateMinutes = $attendances->sum(function ($row) use ($graceMinutes) {
            $late = max(0, (int) ($row->late_minutes ?? 0));

            return max(0, $late - $graceMinutes);
        });

        if (($config['late_deduction_type'] ?? '') === 'per_minute') {
            return round($effectiveLateMinutes * $value, 2);
        }

        $effectiveLateDays = $attendances->filter(function ($row) use ($graceMinutes) {
            $late = max(0, (int) ($row->late_minutes ?? 0));

            return max(0, $late - $graceMinutes) > 0;
        })->count();

        return round($effectiveLateDays * $value, 2);
    }

    /**
     * Advance (سلف) deduction: sum of min(monthly_deduction, remaining_balance) for approved/disbursed advances
     */
    protected function calculateAdvanceDeduction(int $userId, int $year, int $month): float
    {
        $advances = SalaryAdvanceRequest::where('user_id', $userId)
            ->where('status', 'disbursed') // المعتمدة غير المصروفة لا تُخصم
            ->where('remaining_balance', '>', 0)
            ->get();

        $total = 0;
        foreach ($advances as $adv) {
            $monthly = (float) $adv->calculateMonthlyDeduction();
            $deduct = min($monthly, (float) $adv->remaining_balance);
            $total += $deduct;
        }

        return round($total, 2);
    }

    /**
     * Unpaid leave deduction: unpaid approved leave days in month * (base_salary * daily_ratio)
     *
     * @param  array<string, mixed>  $config
     */
    protected function calculateLeaveDeduction(int $userId, int $year, int $month, float $baseSalary, array $config): float
    {
        $ratio = (float) ($config['leave_deduction_daily_ratio'] ?? (1 / max(1, (int) \App\Models\ModuleSetting::get('hr.salary_day_divisor', 30))));
        $firstDay = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $lastDay = $firstDay->copy()->endOfMonth();

        $leaves = Leave::where('user_id', $userId)
            ->where('status', 'approved')
            ->where('is_paid', false)
            ->where('start_date', '<=', $lastDay)
            ->where('end_date', '>=', $firstDay)
            ->get();

        $unpaidDays = 0;
        foreach ($leaves as $leave) {
            $start = $leave->start_date->max($firstDay);
            $end = $leave->end_date->min($lastDay);
            $unpaidDays += $start->diffInDays($end) + 1;
        }

        if ($unpaidDays <= 0) {
            return 0;
        }

        $dailyRate = $baseSalary * $ratio;

        return round($unpaidDays * $dailyRate, 2);
    }

    protected function buildBreakdownArray(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $info = self::BREAKDOWN_KEYS[$key] ?? null;
            if (! $info) {
                continue;
            }
            $v = (float) $value;
            if ($v == 0 && in_array($key, ['deduction_other'], true)) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => $info['label'],
                'value' => $v,
                'type' => $info['type'],
            ];
        }

        return $out;
    }

    /**
     * Build full breakdown details for response (كل البنود مع الإجماليات)
     */
    protected function buildFullBreakdownDetails(array $values, float $netSalary): array
    {
        $details = [];
        foreach ($values as $key => $value) {
            $info = self::BREAKDOWN_KEYS[$key] ?? null;
            if (! $info || ((float) $value == 0 && $key === 'deduction_other')) {
                continue;
            }
            $details[$key] = [
                'label' => $info['label'],
                'value' => (float) $value,
                'type' => $info['type'],
            ];
        }
        $totalIncome = collect($details)->where('type', 'income')->sum('value');
        $totalDeductions = collect($details)->where('type', 'deduction')->sum('value');
        $details['_totals'] = [
            'total_income' => $totalIncome,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
        ];

        return $details;
    }

    protected function emptyBreakdown(): array
    {
        return [
            'base_salary' => 0,
            'bonuses' => 0,
            'transport_allowance' => 0,
            'overtime' => 0,
            'deduction_late' => 0,
            'deduction_advance' => 0,
            'deduction_leave' => 0,
            'deduction_misconduct' => 0,
            'deduction_other' => 0,
            'total_income' => 0,
            'total_deductions' => 0,
            'net_salary' => 0,
            'breakdown' => [],
            'breakdown_details' => ['_totals' => ['total_income' => 0, 'total_deductions' => 0, 'net_salary' => 0]],
        ];
    }

    /**
     * Apply calculated breakdown to a Salary model (persist breakdown and sync base_salary, bonuses, overtime, deductions, net_salary).
     */
    public function applyToSalary(Salary $salary, array $calculated): void
    {
        $salary->base_salary = $calculated['base_salary'];
        $salary->bonuses = $calculated['bonuses'];
        $salary->overtime = $calculated['overtime'];
        $totalDeductions = $calculated['deduction_late'] + $calculated['deduction_advance']
            + $calculated['deduction_leave'] + $calculated['deduction_misconduct'] + $calculated['deduction_other'];
        $salary->deductions = $totalDeductions;
        $salary->breakdown = $calculated['breakdown'];
        $salary->net_salary = $calculated['net_salary'];
    }
}
