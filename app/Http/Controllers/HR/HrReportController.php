<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\Department;
use App\Models\EmployeePerformance;
use App\Models\Finance\CostCenter;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Penalty;
use App\Models\PenaltyType;
use App\Models\PermissionRequest;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvancePostponement;
use App\Models\SalaryAdvanceRequest;
use App\Models\ShortLeaveRequest;
use App\Models\TrainingCourse;
use App\Models\TrainingNomination;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\Finance\JournalEntryService;
use App\Services\HR\PayrollCalculationService;
use App\Support\Exports\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * صفحة تقارير الموارد البشرية: نفس تصميم تقارير المخزون، بنفس المرشحات في العرض والتصدير.
 * النطاق كله يمر بـ employees(): المستأجر والفرع والقسم والموظف.
 */
class HrReportController extends Controller
{
    public const REPORTS = [
        'employees' => 'الموظفين والتعيينات',
        'headcount' => 'توزيع الموظفين',
        'attendance' => 'الحضور والتأخير والغياب',
        'site_hours' => 'ساعات مواقع العمل',
        'leaves' => 'الإجازات',
        'leave_balances' => 'أرصدة الإجازات',
        'short_leaves' => 'الإجازات القصيرة',
        'permissions' => 'الأذونات',
        'overtime' => 'الساعات الإضافية',
        'salaries' => 'الرواتب',
        'salary_cost' => 'تكلفة المشاريع ومراكز التكلفة',
        'advances' => 'السلف والأقساط',
        'adjustments' => 'الإضافات والخصومات',
        'insurance' => 'التأمينات',
        'openings' => 'الوظائف المطلوبة',
        'applicants' => 'المتقدمين للوظائف',
        'appraisals' => 'تقييم الأداء',
        'awards' => 'الحوافز والتقدير',
        'training' => 'التدريب',
        'penalties' => 'الجزاءات',
    ];

    /** تقارير مبالغ: تلزمها hr.salaries.view_all فوق صلاحية التقارير. */
    public const MONEY_REPORTS = ['salaries', 'salary_cost', 'advances', 'adjustments', 'insurance'];

    private const STATUS = [
        'pending' => 'قيد الانتظار', 'approved' => 'معتمد', 'rejected' => 'مرفوض', 'cancelled' => 'ملغي', 'paid' => 'مصروف',
        'hr_approved' => 'معتمد من الموارد البشرية', 'disbursed' => 'مصروفة', 'repaid' => 'مسددة', 'completed' => 'مكتمل',
        'active' => 'نشط', 'inactive' => 'غير نشط', 'suspended' => 'موقوف', 'on_leave' => 'في إجازة', 'terminated' => 'منتهي الخدمة',
        'open' => 'مفتوحة', 'closed' => 'مغلقة',
        'new' => 'جديد', 'screening' => 'فرز', 'interview' => 'مقابلة', 'offer' => 'عرض', 'hired' => 'تم التعيين',
    ];

    public function index(Request $request): InertiaResponse
    {
        $report = $this->reportKey($request);
        $employees = $this->employees($request);
        $money = $this->money($request);
        $rows = ['data' => [], 'total' => 0, 'current_page' => 1, 'per_page' => 20];
        $columns = [];

        if ($report) {
            [$cols, $all] = $this->build($report, $request, $employees);
            $page = max(1, (int) $request->query('page', 1));
            $rows = new LengthAwarePaginator($all->forPage($page, 20)->values(), $all->count(), 20, $page);
            $columns = collect($cols)->map(fn ($t, $k) => ['title' => $t, 'key' => $k, 'sortable' => false])->values();
        }

        $tid = $request->user()->tenant_id;

        return Inertia::render('HR/Reports/Index', [
            'report' => $report,
            'reports' => $money ? self::REPORTS : array_diff_key(self::REPORTS, array_flip(self::MONEY_REPORTS)),
            'columns' => $columns,
            'rows' => $rows,
            'filters' => $request->only(['from', 'to', 'department_id', 'employee_id']),
            'options' => [
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                'employees' => User::query()->whereHrEmployeesRoster()
                    ->when($tid, fn ($q) => $q->where('tenant_id', $tid))
                    ->when($request->user()->shouldScopeQueriesToBranch(), fn ($q) => $q->where('branch_id', $request->user()->branch_id))
                    ->orderBy('name')->get(['id', 'name']),
            ],
            'dash' => $report ? null : $this->dash($request, $employees),
        ]);
    }

    public function export(Request $request)
    {
        $report = $this->reportKey($request) ?? 'employees';
        [$cols, $rows] = $this->build($report, $request, $this->employees($request));
        $rows = $rows->map(fn ($r) => array_map(fn ($k) => $r[$k] ?? '', array_keys($cols)))->all();

        return CsvExporter::downloadResponse("hr-{$report}-".now()->format('Ymd').'.csv', CsvExporter::build(array_values($cols), $rows));
    }

    private function reportKey(Request $request): ?string
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'integer'], 'employee_id' => ['nullable', 'integer'],
        ]);
        $report = (string) $request->query('report', '');
        if (! isset(self::REPORTS[$report])) {
            return null;
        }
        abort_if(in_array($report, self::MONEY_REPORTS, true) && ! $this->money($request), 403);

        return $report;
    }

    private function money(Request $request): bool
    {
        return $request->user()->canSeeSalaryOf() && ! $request->user()->isMoneyBlind();
    }

    /** @return Collection<int, User> مفهرسة بالمعرّف */
    private function employees(Request $request): Collection
    {
        $user = $request->user();

        return User::query()->whereHrEmployeesRoster()->with(['department:id,name', 'designation:id,name,name_ar'])
            ->when($user->tenant_id, fn ($q) => $q->where('tenant_id', $user->tenant_id))
            ->when($user->shouldScopeQueriesToBranch(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', (int) $request->department_id))
            ->when($request->filled('employee_id'), fn ($q) => $q->whereKey((int) $request->employee_id))
            ->orderBy('name')->get()->keyBy('id');
    }

    private function between(Builder $q, Request $request, string $column): Builder
    {
        return $q->when($request->filled('from'), fn ($q) => $q->whereDate($column, '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate($column, '<=', $request->to));
    }

    /** للسجلات الشهرية (year/month). */
    private function months(Builder $q, Request $request): Builder
    {
        $key = fn (string $d) => (int) Carbon::parse($d)->format('Y') * 100 + (int) Carbon::parse($d)->format('n');

        return $q->when($request->filled('from'), fn ($q) => $q->whereRaw('year * 100 + month >= ?', [$key($request->from)]))
            ->when($request->filled('to'), fn ($q) => $q->whereRaw('year * 100 + month <= ?', [$key($request->to)]));
    }

    private function label(?string $status): string
    {
        return self::STATUS[$status] ?? (string) $status;
    }

    private function day(mixed $date): ?string
    {
        return $date ? Carbon::parse($date)->toDateString() : null;
    }

    /**
     * shortcut: الصفوف تُبنى كلها في الذاكرة ثم تُقسم صفحات؛ لو كبرت الجداول حوّل الثقيل منها لـ paginate في الاستعلام.
     *
     * @return array{0: array<string,string>, 1: Collection<int, array<string,mixed>>}
     */
    private function build(string $report, Request $request, Collection $employees): array
    {
        $ids = $employees->keys();
        $money = $this->money($request);
        $who = fn ($userId) => [
            'employee' => $employees[$userId]->name,
            'department' => $employees[$userId]->department?->name,
        ];
        $base = ['employee' => 'الموظف', 'department' => 'القسم'];
        $of = fn (string $model) => $model::query()->whereIn('user_id', $ids);
        $rows = fn (Collection $c, \Closure $map) => $c->map(fn ($m) => $who($m->user_id) + $map($m))->values();

        switch ($report) {
            case 'employees':
                $list = $employees->filter(function (User $u) use ($request) {
                    $joined = $this->day($u->joining_date);

                    return (! $request->filled('from') || ($joined && $joined >= $request->from))
                        && (! $request->filled('to') || ($joined && $joined <= $request->to));
                });

                return [['code' => 'الكود'] + $base + ['designation' => 'المسمى', 'status' => 'الحالة', 'joined' => 'تاريخ التعيين', 'left' => 'تاريخ انتهاء الخدمة'],
                    $list->map(fn (User $u) => $who($u->id) + ['code' => $u->employee_code, 'designation' => $u->designation?->name_ar ?: $u->designation?->name,
                        'status' => $this->label($u->status), 'joined' => $this->day($u->joining_date), 'left' => $this->day($u->termination_date)])->values()];

            case 'headcount':
                return [['department' => 'القسم', 'designation' => 'المسمى', 'status' => 'الحالة', 'count' => 'العدد'],
                    $employees->groupBy(fn (User $u) => $u->department_id.'|'.$u->designation_id.'|'.$u->status)->map(fn (Collection $g) => [
                        'department' => $g->first()->department?->name, 'designation' => $g->first()->designation?->name_ar ?: $g->first()->designation?->name,
                        'status' => $this->label($g->first()->status), 'count' => $g->count(),
                    ])->sortBy('department')->values()];

            case 'attendance':
                $att = $this->between($of(Attendance::class), $request, 'date')->get()->groupBy('user_id');

                return [$base + ['present' => 'أيام الحضور', 'late' => 'مرات التأخير', 'late_minutes' => 'دقائق التأخير', 'early' => 'انصراف مبكر', 'absent' => 'أيام الغياب', 'leave' => 'أيام الإجازة', 'hours' => 'الساعات'],
                    $att->map(fn (Collection $g, $uid) => $who($uid) + [
                        'present' => $g->filter(fn ($a) => $a->check_in || in_array($a->status, ['present', 'late', 'half_day'], true))->count(),
                        'late' => $g->where('is_late', true)->count(), 'late_minutes' => (int) $g->sum('late_minutes'),
                        'early' => $g->where('is_early_leave', true)->count(), 'absent' => $g->where('status', 'absent')->count(),
                        'leave' => $g->where('status', 'on_leave')->count(), 'hours' => round($g->sum('total_hours') / 60, 2),
                    ])->sortBy('employee')->values()];

            case 'site_hours':
                $sites = WorkSite::withTrashed()->with('project:id,name')->get()->keyBy('id');
                $att = $this->between($of(Attendance::class), $request, 'date')->where('total_hours', '>', 0)->get(['user_id', 'date', 'total_hours']);

                return [['site' => 'موقع العمل', 'project' => 'المشروع', 'employees' => 'عدد الموظفين', 'days' => 'أيام العمل', 'hours' => 'الساعات'],
                    $att->groupBy(fn ($a) => (int) $employees[$a->user_id]->work_site_id)->map(fn (Collection $g, $site) => [
                        'site' => $sites[$site]->name ?? 'بدون موقع', 'project' => $sites[$site]?->project?->name ?? null,
                        'employees' => $g->unique('user_id')->count(), 'days' => $g->count(), 'hours' => round($g->sum('total_hours') / 60, 2),
                    ])->sortByDesc('hours')->values()];

            case 'leaves':
                $types = LeaveType::query()->get()->keyBy('id');
                $list = $of(Leave::class)
                    ->when($request->filled('from'), fn ($q) => $q->whereDate('end_date', '>=', $request->from))
                    ->when($request->filled('to'), fn ($q) => $q->whereDate('start_date', '<=', $request->to))
                    ->orderByDesc('start_date')->get();

                return [$base + ['type' => 'النوع', 'start' => 'من', 'end' => 'إلى', 'days' => 'الأيام', 'status' => 'الحالة'],
                    $rows($list, fn (Leave $l) => ['type' => $types[$l->leave_type_id]?->name_ar ?? $types[$l->leave_type_id]?->name ?? null,
                        'start' => $this->day($l->start_date), 'end' => $this->day($l->end_date), 'days' => (float) $l->total_days, 'status' => $this->label($l->status)])];

            case 'leave_balances':
                $types = LeaveType::query()->get()->keyBy('id');
                $year = (int) substr((string) ($request->to ?: now()->toDateString()), 0, 4);

                return [$base + ['type' => 'النوع', 'year' => 'السنة', 'allocated' => 'المخصص', 'used' => 'المستخدم', 'remaining' => 'المتبقي', 'carried' => 'المرحّل'],
                    $rows($of(LeaveBalance::class)->where('year', $year)->whereIn('leave_type_id', $types->keys())->orderBy('user_id')->get(), fn ($b) => [
                        'type' => $types[$b->leave_type_id]->name_ar ?: $types[$b->leave_type_id]->name, 'year' => $b->year,
                        'allocated' => (float) $b->total_allocated, 'used' => (float) $b->used, 'remaining' => (float) $b->remaining, 'carried' => (float) $b->carried_forward])];

            case 'short_leaves':
                $kinds = ['half_day' => 'نصف يوم', 'early_leave' => 'انصراف مبكر', 'late_arrival' => 'حضور متأخر', 'other' => 'أخرى'];

                return [$base + ['date' => 'التاريخ', 'type' => 'النوع', 'start' => 'من', 'end' => 'إلى', 'minutes' => 'الدقائق', 'status' => 'الحالة'],
                    $rows($this->between($of(ShortLeaveRequest::class), $request, 'date')->orderByDesc('date')->get(), fn ($s) => [
                        'date' => $this->day($s->date), 'type' => $kinds[$s->type] ?? $s->type, 'start' => substr((string) $s->getRawOriginal('start_time'), 0, 5),
                        'end' => substr((string) $s->getRawOriginal('end_time'), 0, 5), 'minutes' => (int) $s->duration_minutes, 'status' => $this->label($s->status)])];

            case 'permissions':
                $kinds = PermissionRequest::getRequestTypes();

                return [$base + ['type' => 'النوع', 'title' => 'العنوان', 'start' => 'من', 'end' => 'إلى', 'status' => 'الحالة'],
                    $rows($this->between($of(PermissionRequest::class), $request, 'start_date')->orderByDesc('start_date')->get(), fn ($p) => [
                        'type' => $kinds[$p->type] ?? $p->type, 'title' => $p->title, 'start' => $this->day($p->start_date), 'end' => $this->day($p->end_date), 'status' => $this->label($p->status)])];

            case 'overtime':
                return [$base + ['period' => 'الشهر', 'hours' => 'الساعات'] + ($money ? ['amount' => 'المبلغ'] : []) + ['status' => 'الحالة'],
                    $rows($this->months($of(OvertimeRequest::class), $request)->orderByDesc('year')->orderByDesc('month')->get(), fn ($o) => [
                        'period' => sprintf('%d-%02d', $o->year, $o->month), 'hours' => round($o->minutes / 60, 2), 'status' => $this->label($o->status),
                    ] + ($money ? ['amount' => (float) $o->amount] : []))];

            case 'salaries':
                return [$base + ['period' => 'الشهر', 'base' => 'الأساسي', 'bonuses' => 'الإضافات', 'overtime' => 'الإضافي', 'deductions' => 'الخصومات', 'net' => 'الصافي', 'employer' => 'تأمينات الشركة', 'status' => 'الحالة'],
                    $rows($this->months($of(Salary::class), $request)->orderByDesc('year')->orderByDesc('month')->get(), fn (Salary $s) => [
                        'period' => sprintf('%d-%02d', $s->year, $s->month), 'base' => (float) $s->base_salary, 'bonuses' => (float) $s->bonuses,
                        'overtime' => (float) $s->overtime, 'deductions' => (float) $s->deductions, 'net' => (float) $s->net_salary,
                        'employer' => (float) $s->employer_insurance, 'status' => $this->label($s->status)])];

            case 'salary_cost':
                $journal = app(JournalEntryService::class);
                $totals = [];
                foreach ($this->months($of(Salary::class), $request)->where('status', '!=', 'cancelled')->get() as $salary) {
                    [$posted, $split] = $journal->salaryCenterAmounts($salary);
                    foreach ($split as $center => $amount) {
                        $totals[$center] ??= ['amount' => 0.0, 'posted' => 0.0, 'users' => []];
                        $totals[$center]['amount'] += $amount;
                        $totals[$center]['posted'] += $posted ? $amount : 0;
                        $totals[$center]['users'][$salary->user_id] = true;
                    }
                }
                $names = CostCenter::whereIn('id', array_keys($totals))->pluck('name', 'id');

                return [['center' => 'المشروع / مركز التكلفة', 'employees' => 'عدد الموظفين', 'amount' => 'التكلفة', 'posted' => 'منها مرحّل بقيود'],
                    collect($totals)->map(fn ($t, $id) => ['center' => $names[$id] ?? 'بدون مركز تكلفة', 'employees' => count($t['users']),
                        'amount' => round($t['amount'], 2), 'posted' => round($t['posted'], 2)])->sortByDesc('amount')->values()];

            case 'advances':
                $list = $this->between($of(SalaryAdvanceRequest::class), $request, 'created_at')->orderByDesc('created_at')->get();
                $postponed = SalaryAdvancePostponement::whereIn('salary_advance_request_id', $list->pluck('id'))->pluck('salary_advance_request_id')->countBy();

                return [$base + ['date' => 'تاريخ الطلب', 'amount' => 'المبلغ', 'months' => 'عدد الأقساط', 'installment' => 'القسط الشهري', 'remaining' => 'المتبقي', 'postponed' => 'مرات التأجيل', 'status' => 'الحالة'],
                    $rows($list, fn ($a) => ['date' => $this->day($a->created_at), 'amount' => (float) $a->amount,
                        'months' => $a->repayment_type === 'installments' ? (int) $a->installment_months : 1, 'installment' => (float) $a->monthly_deduction,
                        'remaining' => (float) $a->remaining_balance, 'postponed' => $postponed[$a->id] ?? 0, 'status' => $this->label($a->status)])];

            case 'adjustments':
                $kinds = ['addition' => 'إضافة', 'bonus' => 'إضافة', 'deduction' => 'خصم'];

                return [$base + ['period' => 'الشهر', 'type' => 'النوع', 'amount' => 'المبلغ', 'reason' => 'السبب', 'status' => 'الحالة'],
                    $rows($this->months($of(SalaryAdjustmentRequest::class), $request)->orderByDesc('year')->orderByDesc('month')->get(), fn ($a) => [
                        'period' => sprintf('%d-%02d', $a->year, $a->month), 'type' => $kinds[$a->type] ?? $a->type, 'amount' => (float) $a->amount,
                        'reason' => $a->reason, 'status' => $this->label($a->status)])];

            case 'insurance':
                $payroll = app(PayrollCalculationService::class);
                $monthEnd = Carbon::parse($request->to ?: now())->endOfMonth();

                return [$base + ['social_number' => 'الرقم التأميني', 'wage' => 'الأجر التأميني', 'social_employee' => 'اجتماعي - الموظف', 'social_employer' => 'اجتماعي - الشركة', 'medical_employee' => 'طبي - الموظف', 'medical_employer' => 'طبي - الشركة'],
                    $employees->filter(fn (User $u) => $u->status !== 'terminated' && ($u->social_insured || $u->medical_insured))->map(fn (User $u) => $who($u->id) + [
                        'social_number' => $u->social_insurance_number, 'wage' => $u->social_insured ? (float) $u->social_insurable_wage : null,
                    ] + $payroll->insuranceShares($u, $monthEnd))->values()];

            case 'openings':
                $list = $this->between(JobOpening::query(), $request, 'created_at')
                    ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', (int) $request->department_id))
                    ->orderByDesc('id')->get();
                $departments = Department::withTrashed()->pluck('name', 'id');
                $counts = JobApplicant::whereIn('job_opening_id', $list->pluck('id'))->get(['job_opening_id', 'status'])->groupBy('job_opening_id');
                $stages = collect(JobApplicant::STATUSES)->mapWithKeys(fn ($s) => [$s => $this->label($s)])->all();

                return [['title' => 'الوظيفة', 'department' => 'القسم', 'status' => 'الحالة', 'total' => 'المتقدمين'] + $stages,
                    $list->map(fn ($o) => ['title' => $o->title, 'department' => $departments[$o->department_id] ?? null, 'status' => $this->label($o->status),
                        'total' => ($counts[$o->id] ?? collect())->count()]
                        + collect(JobApplicant::STATUSES)->mapWithKeys(fn ($s) => [$s => ($counts[$o->id] ?? collect())->where('status', $s)->count()])->all())->values()];

            case 'applicants':
                $openings = JobOpening::query()
                    ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', (int) $request->department_id))
                    ->pluck('title', 'id');
                $list = $this->between(JobApplicant::query(), $request, 'created_at')
                    ->when($request->filled('department_id'), fn ($q) => $q->whereIn('job_opening_id', $openings->keys()))
                    ->orderByDesc('id')->get();

                return [['name' => 'المتقدم', 'opening' => 'الوظيفة', 'phone' => 'الهاتف', 'experience' => 'سنوات الخبرة', 'status' => 'الحالة', 'date' => 'تاريخ التقديم'],
                    $list->map(fn ($a) => ['name' => $a->name, 'opening' => $openings[$a->job_opening_id] ?? null, 'phone' => $a->phone,
                        'experience' => $a->experience_years, 'status' => $this->label($a->status), 'date' => $this->day($a->created_at)])->values()];

            case 'appraisals':
                return [$base + ['period' => 'الشهر', 'score' => 'درجة الأداء', 'attendance' => 'نسبة الحضور %', 'late' => 'مرات التأخير', 'leave_days' => 'أيام الإجازة', 'feedback' => 'رأي المدير'],
                    $rows($this->months($of(EmployeePerformance::class), $request)->orderByDesc('year')->orderByDesc('month')->get(), fn ($p) => [
                        'period' => sprintf('%d-%02d', $p->year, $p->month), 'score' => (float) $p->performance_score, 'attendance' => (float) $p->attendance_percentage,
                        'late' => (int) $p->late_count, 'leave_days' => (float) $p->leave_days, 'feedback' => $p->manager_feedback])];

            case 'awards':
                $types = AwardType::query()->get()->keyBy('id');

                return [$base + ['date' => 'التاريخ', 'award' => 'التقدير', 'type' => 'النوع'] + ($money ? ['value' => 'القيمة'] : []),
                    $rows($this->between($of(Appreciation::class), $request, 'award_date')->orderByDesc('award_date')->get(), fn ($a) => [
                        'date' => $this->day($a->award_date), 'award' => $a->award_name, 'type' => $types[$a->award_type_id]?->name_ar ?? $types[$a->award_type_id]?->name ?? null,
                    ] + ($money ? ['value' => (float) $a->value] : []))];

            case 'training':
                $courses = $this->between(TrainingCourse::withTrashed(), $request, 'starts_on')->get()->keyBy('id');

                return [$base + ['course' => 'الدورة', 'provider' => 'الجهة', 'start' => 'تبدأ', 'end' => 'تنتهي'] + ($money ? ['cost' => 'التكلفة للفرد'] : []) + ['status' => 'حالة الترشيح'],
                    $rows($of(TrainingNomination::class)->whereIn('training_course_id', $courses->keys())->orderByDesc('id')->get(), fn ($n) => [
                        'course' => $courses[$n->training_course_id]->title, 'provider' => $courses[$n->training_course_id]->provider,
                        'start' => $this->day($courses[$n->training_course_id]->starts_on), 'end' => $this->day($courses[$n->training_course_id]->ends_on),
                        'status' => $this->label($n->status),
                    ] + ($money ? ['cost' => (float) $courses[$n->training_course_id]->cost_per_person] : []))];

            case 'penalties':
                $types = PenaltyType::query()->pluck('name', 'id');

                return [$base + ['date' => 'التاريخ', 'type' => 'نوع الجزاء', 'reason' => 'السبب'],
                    $rows($this->between($of(Penalty::class), $request, 'penalty_date')->orderByDesc('penalty_date')->get(), fn ($p) => [
                        'date' => $this->day($p->penalty_date), 'type' => $types[$p->penalty_type_id] ?? null, 'reason' => $p->reason])];
        }

        abort(404);
    }

    /** أرقام لوحة التقارير (بدون ?report). */
    private function dash(Request $request, Collection $employees): array
    {
        $ids = $employees->keys();
        $late = $this->between(Attendance::query()->whereIn('user_id', $ids), $request, 'date')->where('is_late', true)->pluck('user_id');
        $end = Carbon::parse($request->to ?: now())->startOfMonth();
        $types = LeaveType::query()->get()->keyBy('id');

        return [
            'employees' => $employees->count(),
            'active' => $employees->where('status', 'active')->count(),
            'late' => $late->count(),
            'pending_leaves' => Leave::query()->whereIn('user_id', $ids)->where('status', 'pending')->count(),
            'open_openings' => JobOpening::query()->where('status', 'open')->count(),
            'net' => $this->money($request)
                ? round((float) $this->months(Salary::query()->whereIn('user_id', $ids), $request)->where('status', '!=', 'cancelled')->sum('net_salary'), 2)
                : null,
            'top_late' => $late->countBy()->sortDesc()->take(4)->map(fn ($count, $id) => ['id' => $id, 'name' => $employees[$id]->name, 'count' => $count])->values(),
            'hires' => collect(range(5, 0))->map(function (int $i) use ($employees, $end) {
                $m = $end->copy()->subMonths($i);

                return ['label' => $m->translatedFormat('F'), 'from' => $m->toDateString(), 'to' => $m->copy()->endOfMonth()->toDateString(),
                    'value' => $employees->filter(fn (User $u) => $this->day($u->joining_date) && Carbon::parse($u->joining_date)->isSameMonth($m))->count()];
            }),
            'departments' => $employees->groupBy(fn (User $u) => (int) $u->department_id)->sortByDesc->count()
                ->map(fn (Collection $g) => ['id' => $g->first()->department_id, 'name' => $g->first()->department?->name ?? 'بدون قسم', 'count' => $g->count()])->values(),
            'latest' => Leave::query()->whereIn('user_id', $ids)->orderByDesc('id')->limit(5)->get()
                ->map(fn (Leave $l) => ['id' => $l->id, 'employee' => $employees[$l->user_id]->name, 'type' => $types[$l->leave_type_id]?->name_ar ?? $types[$l->leave_type_id]?->name ?? '-',
                    'start' => $this->day($l->start_date), 'days' => (float) $l->total_days, 'status' => $this->label($l->status), 'tone' => $l->status === 'approved' ? 'in' : ($l->status === 'rejected' ? 'out' : 'neutral')]),
        ];
    }
}
