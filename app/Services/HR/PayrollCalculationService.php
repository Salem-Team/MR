<?php

namespace App\Services\HR;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\MedicalInsurancePlan;
use App\Models\ModuleSetting;
use App\Models\OvertimeRequest;
use App\Models\PayrollSchema;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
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
        'deduction_absence' => ['label' => 'خصم غياب', 'type' => 'deduction'],
        'deduction_other' => ['label' => 'خصومات أخرى', 'type' => 'deduction'],
        'deduction_insurance' => ['label' => 'التأمينات (حصة الموظف)', 'type' => 'deduction'],
        'adjustment_addition' => ['label' => 'إضافات معتمدة', 'type' => 'income'],
        'deduction_adjustment' => ['label' => 'خصومات معتمدة', 'type' => 'deduction'],
    ];

    /** رواتب عُدّلت قبل إصلاح النموذج محفوظة بالاسم العربي مكان المفتاح. */
    public const ADVANCE_KEYS = ['deduction_advance', 'خصم سلف'];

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
        $config = $this->configForUser($user);

        // بالساعة: دقائق التأخير غير مدفوعة أصلاً فلا تُخصم مرة ثانية
        return $user->pay_type === 'hourly' ? ['late_deduction_value' => 0] + $config : $config;
    }

    /**
     * @return array<string, mixed>
     */
    private function configForUser(User $user): array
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

        $wage = $user->isPaidByAttendance() ? $this->attendanceWage($user, $year, $month) : null;
        if ($wage && $overrideBaseSalary === null) {
            $baseSalary = $wage['amount'];
        }

        // متى وُجد طلب إضافي للشهر فالمعتمد منه فقط هو الإضافي، ولا يُجمع معه إدخال يدوي
        $overtime = $this->requestedOvertime($userId, $year, $month) ?? $overtime;

        // الحوافز بنود مستقلة في breakdown، لا تدخل في bonuses
        $incentiveSum = $this->sumIncentiveItems($config['incentive_items'] ?? []);

        $transportAllowance = (float) ($config['transport_allowance_default'] ?? 0);
        $deductionLate = $this->calculateLateDeduction($userId, $year, $month, $config);
        $deductionAdvance = $this->calculateAdvanceDeduction($userId, $year, $month);
        // من يقبض على حضوره لا يُحسب له يوم الغياب أو الإجازة أصلاً، فلا يُخصم
        $deductionLeave = $wage ? 0 : $this->calculateLeaveDeduction($userId, $year, $month, $baseSalary, $config);
        $deductionMisconduct = $overrideMisconduct ?? (float) ($config['misconduct_deduction_default'] ?? 0);
        $deductionAbsence = $wage ? 0 : $this->calculateAbsenceDeduction($user, $year, $month, $baseSalary, $config);
        $deductionOther = $existing ? $this->manualDeductions($existing) : 0;
        // بعد اعتماد HR فقط
        $adjustments = SalaryAdjustmentRequest::where('user_id', $userId)
            ->where('year', $year)->where('month', $month)->where('status', 'approved')
            ->get(['type', 'amount']);
        $adjustmentAddition = round((float) $adjustments->where('type', 'addition')->sum('amount'), 2);
        $adjustmentDeduction = round((float) $adjustments->where('type', 'deduction')->sum('amount'), 2);

        $totalIncome = $baseSalary + $bonuses + $transportAllowance + $overtime + $incentiveSum + $adjustmentAddition;
        $totalDeductions = $deductionLate + $deductionAdvance + $deductionLeave + $deductionMisconduct + $deductionAbsence + $deductionOther + $adjustmentDeduction;
        $insurance = $this->insuranceShares($user, $lastDay);
        // لا يزيد خصم الموظف على ما تبقى من دخله، وإلا اختل قيد الراتب
        $deductionInsurance = round(min($insurance['employee'], max(0, $totalIncome - $totalDeductions)), 2);
        $totalDeductions += $deductionInsurance;
        $netSalary = max(0, $totalIncome - $totalDeductions);

        // Store only items not already on salary model (base_salary, bonuses, overtime, deductions)
        $breakdownArray = $this->buildBreakdownArray([
            'transport_allowance' => $transportAllowance,
            'deduction_late' => $deductionLate,
            'deduction_advance' => $deductionAdvance,
            'deduction_leave' => $deductionLeave,
            'deduction_misconduct' => $deductionMisconduct,
            'deduction_absence' => $deductionAbsence,
            'deduction_other' => $deductionOther,
            'deduction_insurance' => $deductionInsurance,
            'adjustment_addition' => $adjustmentAddition,
            'deduction_adjustment' => $adjustmentDeduction,
        ], $insurance['employer']);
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
            'deduction_absence' => $deductionAbsence,
            'deduction_other' => $deductionOther,
            'deduction_insurance' => $deductionInsurance,
            'adjustment_addition' => $adjustmentAddition,
            'deduction_adjustment' => $adjustmentDeduction,
        ], $netSalary);

        return [
            'base_salary' => $baseSalary,
            'pay_basis' => $wage['label'] ?? null,
            'bonuses' => $bonuses,
            'transport_allowance' => $transportAllowance,
            'overtime' => $overtime,
            'deduction_late' => $deductionLate,
            'deduction_advance' => $deductionAdvance,
            'deduction_leave' => $deductionLeave,
            'deduction_misconduct' => $deductionMisconduct,
            'deduction_absence' => $deductionAbsence,
            'deduction_other' => $deductionOther,
            'deduction_insurance' => $deductionInsurance,
            'adjustment_addition' => $adjustmentAddition,
            'deduction_adjustment' => $adjustmentDeduction,
            'total_income' => $totalIncome,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
            'breakdown' => $breakdownArray,
            'breakdown_details' => $fullDetails,
        ];
    }

    /**
     * أجر من يقبض باليومية أو بالساعة = الحضور × السعر. نصف اليوم الذي تسجله الموارد البشرية بنصف يومية.
     *
     * @return array{amount: float, label: string}
     */
    public function attendanceWage(User $user, int $year, int $month): array
    {
        $rows = Attendance::where('user_id', $user->id)->inMonth($year, $month)->worked()->get(['id', 'date', 'status', 'check_out', 'total_hours']);
        $rate = (float) $user->salary;
        $number = fn (float $n) => rtrim(rtrim(number_format($n, 2), '0'), '.');

        if ($user->pay_type === 'daily') {
            $days = $rows->sum(fn ($a) => $a->status === 'half_day' ? 0.5 : 1);

            return ['amount' => round($days * $rate, 2), 'label' => "{$number($days)} يوم × {$number($rate)} ج.م"];
        }

        $hours = $rows->sum('total_hours') / 60; // مخزنة بالدقائق
        $open = $rows->filter(fn ($a) => ! $a->check_out && $a->date->lt(today()))->count();

        return [
            'amount' => round($hours * $rate, 2),
            'label' => "{$number($hours)} ساعة × {$number($rate)} ج.م".($open ? " (لم يُحسب {$open} يوم بلا انصراف)" : ''),
        ];
    }

    /** الخصومات اليدوية فقط من راتب محفوظ: المحسوبة (تأخير/سلف/إجازة/سلوك) يعاد حسابها من مصدرها. */
    protected function manualDeductions(Salary $salary): float
    {
        $computed = [];
        foreach (['deduction_late', 'deduction_advance', 'deduction_leave', 'deduction_misconduct', 'deduction_absence', 'deduction_insurance', 'deduction_adjustment'] as $key) {
            // الفورم يحفظ الاسم العربي مكان المفتاح
            array_push($computed, $key, self::BREAKDOWN_KEYS[$key]['label']);
        }
        $items = collect($salary->breakdown ?? [])->where('type', 'deduction');
        $lumpSum = max(0, (float) $salary->deductions - (float) $items->sum('value'));

        return round($lumpSum + (float) $items->whereNotIn('key', $computed)->sum('value'), 2);
    }

    /**
     * حصتا التأمين الاجتماعي والطبي للشهر المنتهي في $monthEnd (صفر لغير المؤمَّن عليه).
     *
     * @return array{social_employee: float, social_employer: float, medical_employee: float, medical_employer: float, employee: float, employer: float}
     */
    public function insuranceShares(User $user, Carbon $monthEnd): array
    {
        $started = fn ($date) => ! $date || Carbon::parse($date)->lte($monthEnd);
        $shares = ['social_employee' => 0.0, 'social_employer' => 0.0, 'medical_employee' => 0.0, 'medical_employer' => 0.0];

        if ($user->social_insured && $started($user->social_insurance_start_date)) {
            $wage = (float) $user->social_insurable_wage;
            $shares['social_employee'] = round($wage * (float) ModuleSetting::get('hr.insurance_employee_rate') / 100, 2);
            $shares['social_employer'] = round($wage * (float) ModuleSetting::get('hr.insurance_employer_rate') / 100, 2);
        }
        if ($user->medical_insured && $started($user->medical_insurance_start_date)
            && $plan = MedicalInsurancePlan::withoutGlobalScopes()->find($user->medical_plan_id)) {
            $shares['medical_employee'] = round($plan->employee_share, 2);
            $shares['medical_employer'] = round(max(0, $plan->monthly_cost - $plan->employee_share), 2);
        }

        return $shares + [
            'employee' => round($shares['social_employee'] + $shares['medical_employee'], 2),
            'employer' => round($shares['social_employer'] + $shares['medical_employer'], 2),
        ];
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
            ->dueIn($year, $month)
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
            $end = $leave->end_date->min($lastDay->copy()->startOfDay()); // endOfMonth آخر لحظة في اليوم، وكانت تُحسب يوماً زائداً
            $unpaidDays += (int) round($start->diffInDays($end)) + 1;
        }

        if ($unpaidDays <= 0) {
            return 0;
        }

        $dailyRate = $baseSalary * $ratio;

        return round($unpaidDays * $dailyRate, 2);
    }

    /**
     * خصم أيام العمل الماضية بلا حضور ولا إجازة معتمدة. مقفول ما لم يُفعّل hr.deduct_absence.
     *
     * @param  array<string, mixed>  $config
     */
    protected function calculateAbsenceDeduction(User $user, int $year, int $month, float $baseSalary, array $config): float
    {
        if (! ModuleSetting::get('hr.deduct_absence', false) || ! $user->hasPermission('hr.attendance.checkin')) {
            return 0;
        }

        $firstDay = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $from = $user->joining_date ? $firstDay->copy()->max($user->joining_date) : $firstDay;
        $to = $firstDay->copy()->endOfMonth()->min(Carbon::yesterday());
        if ($from->gt($to)) {
            return 0;
        }

        $attended = Attendance::where('user_id', $user->id)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->where(fn ($q) => $q->whereNotNull('check_in')
                ->orWhereIn('status', ['present', 'late', 'half_day', 'on_leave', 'sick_leave', 'casual_leave']))
            ->get(['date'])
            ->map(fn ($a) => $a->date->toDateString())
            ->flip();

        // غير المدفوعة مخصومة في deduction_leave فلا تُخصم هنا مرة ثانية
        $leaves = Leave::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            ->get();

        $holidays = array_flip(preg_split('/\s+/', (string) ModuleSetting::get('hr.official_holidays', ''), -1, PREG_SPLIT_NO_EMPTY));
        $weekend = (array) ModuleSetting::get('hr.weekend_days', ['fri', 'sat']);

        $absentDays = 0;
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $date = $day->toDateString();
            $shift = $user->currentShift($date);
            $isWorkingDay = $shift?->is_active && $shift->working_days
                ? $shift->isWorkingDay($day->englishDayOfWeek)
                : ! in_array(strtolower($day->shortEnglishDayOfWeek), $weekend, true);

            if ($isWorkingDay && ! isset($holidays[$date]) && ! isset($attended[$date])
                && ! $leaves->contains(fn ($l) => $day->betweenIncluded($l->start_date, $l->end_date))) {
                $absentDays++;
            }
        }

        $ratio = (float) ($config['leave_deduction_daily_ratio'] ?? (1 / max(1, (int) ModuleSetting::get('hr.salary_day_divisor', 30))));

        return round($absentDays * $baseSalary * $ratio, 2);
    }

    protected function buildBreakdownArray(array $values, float $employerShare = 0): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $info = self::BREAKDOWN_KEYS[$key] ?? null;
            if (! $info) {
                continue;
            }
            $v = (float) $value;
            if ($v == 0 && ! ($key === 'deduction_insurance' && $employerShare > 0) && in_array($key, ['deduction_absence', 'deduction_other', 'deduction_insurance', 'adjustment_addition', 'deduction_adjustment'], true)) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => $info['label'],
                'value' => $v,
                'type' => $info['type'],
            ] + ($key === 'deduction_insurance' ? ['employer' => $employerShare] : []);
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
            if (! $info || ((float) $value == 0 && in_array($key, ['deduction_absence', 'deduction_other', 'deduction_insurance', 'adjustment_addition', 'deduction_adjustment'], true))) {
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
            'deduction_absence' => 0,
            'deduction_other' => 0,
            'deduction_insurance' => 0,
            'adjustment_addition' => 0,
            'deduction_adjustment' => 0,
            'total_income' => 0,
            'total_deductions' => 0,
            'net_salary' => 0,
            'breakdown' => [],
            'breakdown_details' => ['_totals' => ['total_income' => 0, 'total_deductions' => 0, 'net_salary' => 0]],
        ];
    }

    /** null = لا يوجد طلب إضافي للشهر؛ وإلا فالمعتمد منه. */
    public function requestedOvertime(int $userId, int $year, int $month): ?float
    {
        $requests = OvertimeRequest::where('user_id', $userId)->where('year', $year)->where('month', $month)->get(['status', 'amount']);

        return $requests->isEmpty() ? null : round((float) $requests->where('status', 'approved')->sum('amount'), 2);
    }

    /** راتب الشهر مقفولاً للتعديل؛ يُستدعى داخل transaction. */
    public function lockedSalary(int $userId, int $year, int $month): ?Salary
    {
        return Salary::where('user_id', $userId)->where('year', $year)->where('month', $month)->lockForUpdate()->first();
    }

    /** يعيد حساب راتب معلق بعد تغيير في السلف أو الإضافات والخصومات. غير المعلق لا يُمس. */
    public function recalculatePending(?Salary $salary, string $reason): void
    {
        if ($salary?->status !== 'pending') {
            return;
        }
        // خصم السلوك المحفوظ قد يكون مُدخلاً يدوياً فلا يُستبدل بالافتراضي
        $before = (float) $salary->net_salary;
        $misconduct = collect($salary->breakdown ?? [])->firstWhere('key', 'deduction_misconduct')['value'] ?? null;
        $this->applyToSalary($salary, $this->calculateForUser(
            $salary->user_id, $salary->year, $salary->month, overrideMisconduct: $misconduct === null ? null : (float) $misconduct,
        ));
        $salary->save();
        \App\Services\AuditService::log(Salary::class, $salary->id, 'updated', ['net_salary' => $before], ['net_salary' => (float) $salary->net_salary], $reason);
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
            + $calculated['deduction_leave'] + $calculated['deduction_misconduct'] + $calculated['deduction_absence'] + $calculated['deduction_other'] + $calculated['deduction_adjustment'] + ($calculated['deduction_insurance'] ?? 0);
        $salary->deductions = $totalDeductions;
        $salary->breakdown = $calculated['breakdown'];
        $salary->net_salary = $calculated['net_salary'];
    }
}
