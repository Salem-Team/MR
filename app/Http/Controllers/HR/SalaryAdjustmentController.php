<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** طلبات الإضافة والخصم على الراتب. المبالغ لا يراها إلا صاحبها ومديره ومن يرى راتبه. */
class SalaryAdjustmentController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    private const URL = '/hr/salary-adjustments';

    public function index(): Response
    {
        $user = Auth::user();
        $approves = $user->hasPermission('hr.salary_adjustment.approve');

        $query = SalaryAdjustmentRequest::with(['user:id,name,email,phone,employee_code,manager_id','user.manager:id,name'])->latest('id');
        // canSeeSalaryOf(null) يعني: يرى رواتب الجميع
        if (! $user->canSeeSalaryOf()) {
            $query->ownOrTeamOf($user);
        }

        $page = $query->paginate(20);
        $locked = Salary::whereIn('user_id', $page->pluck('user_id'))->whereIn('status', ['approved', 'paid'])
            ->get(['user_id', 'month', 'year'])->map(fn (Salary $s) => "{$s->user_id}-{$s->year}-{$s->month}")->flip();

        $requests = $page->through(fn (SalaryAdjustmentRequest $r) => [
            'id' => $r->id,
            'user' => $r->user?->only(['id', 'name', 'email', 'phone', 'employee_code']),
            'type' => $r->type,
            'amount' => (float) $r->amount,
            'month' => $r->month,
            'year' => $r->year,
            'reason' => $r->reason,
            'status' => $r->status,
            'awaits_manager' => $r->awaitsManager(),
            'rejection_reason' => $r->rejection_reason,
            'can_manager_act' => $r->canManagerAct($user),
            'can_hr_act' => $approves && $r->canHrAct($user) && $user->canSeeSalaryOf($r->user),
            'installment' => $r->group_id !== null,
            'original' => $r->original_month ? "{$r->original_month}/{$r->original_year}" : null,
            'can_postpone' => $approves && $r->type === 'deduction' && $r->status !== 'rejected'
                && ! $user->isBarredFromOwnRequest($r->user_id) && $user->canSeeSalaryOf($r->user)
                && ! isset($locked["{$r->user_id}-{$r->year}-{$r->month}"]),
        ]);

        return Inertia::render('HR/SalaryAdjustments/Index', [
            'requests' => $requests,
            'employees' => $this->targets($user)->orderBy('name')->get(['id', 'name', 'employee_code']),
            'can' => ['create' => $user->hasPermission('hr.salary_adjustment.create')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $data = $request->validate([
            'user_id' => 'required|integer',
            'type' => ['required', Rule::in(array_keys(SalaryAdjustmentRequest::TYPES))],
            'amount' => 'required|numeric|gt:0|max:9999999',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
            'reason' => 'required|string|max:1000',
            'months' => 'nullable|integer|between:1,24',
        ]);
        $months = $data['type'] === 'deduction' ? (int) ($data['months'] ?? 1) : 1;
        $cents = (int) round($data['amount'] * 100);
        if ($cents < $months) {
            throw ValidationException::withMessages(['months' => 'المبلغ أصغر من أن يُقسم على هذا العدد']);
        }
        unset($data['months']);
        $target = $this->targets($user)->find($data['user_id']);
        abort_unless($target !== null, 403);

        $row = DB::transaction(function () use ($data, $months, $cents, $user, $target) {
            $group = $months > 1 ? (string) Str::uuid() : null;
            $start = Carbon::create($data['year'], $data['month'], 1);
            $share = intdiv($cents, $months);
            for ($i = 0; $i < $months; $i++) {
                $date = $start->copy()->addMonths($i);
                $row = new SalaryAdjustmentRequest([
                    // باقي القسمة على القسط الأخير
                    'amount' => ($i === $months - 1 ? $cents - $share * ($months - 1) : $share) / 100,
                    'month' => $date->month, 'year' => $date->year, 'group_id' => $group,
                    'created_by' => $user->id, 'status' => 'pending',
                ] + $data);
                // المدير الذي يرفع الطلب لمرؤوسه وافق عليه ضمناً
                if ((int) $target->manager_id === (int) $user->id && (int) $target->id !== (int) $user->id) {
                    $row->fill(['manager_approved_by' => $user->id, 'manager_approved_at' => now()]);
                }
                $row->save();
            }

            return $row;
        });
        $this->notifyNext($row);

        return back()->with('success', 'تم إرسال الطلب');
    }

    public function managerApprove(SalaryAdjustmentRequest $adjustment): RedirectResponse
    {
        if ($adjustment->status !== 'pending') {
            return back()->with('error', 'تم البت في الطلب');
        }
        abort_unless($adjustment->canManagerAct(Auth::user()), 403);
        $adjustment->group()->where('status', 'pending')->get()->each->managerApprove(Auth::user());
        $adjustment->refresh();
        $this->notifyNext($adjustment);

        return back()->with('success', 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية');
    }

    public function managerReject(Request $request, SalaryAdjustmentRequest $adjustment): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => 'required|string|max:500']);
        abort_unless($adjustment->canManagerAct(Auth::user()), 403);
        $adjustment->group()->where('status', 'pending')->get()->each->managerReject(Auth::user(), $data['rejection_reason']);
        $this->notifyOwner($adjustment, 'تم رفض الطلب من المدير المباشر');

        return back()->with('success', 'تم رفض الطلب');
    }

    public function approve(SalaryAdjustmentRequest $adjustment, PayrollCalculationService $payroll): RedirectResponse
    {
        $this->authorizeHr($adjustment);

        $error = DB::transaction(function () use ($adjustment, $payroll) {
            $rows = $adjustment->group()->orderBy('year')->orderBy('month')->lockForUpdate()->get();
            if ($rows->contains(fn ($r) => $r->status !== 'pending')) {
                return 'تم البت في الطلب';
            }
            if ($rows->contains->awaitsManager()) {
                return 'بانتظار موافقة المدير المباشر';
            }
            $salaries = [];
            foreach ($rows as $row) {
                $salary = $payroll->lockedSalary($row->user_id, $row->year, $row->month);
                if (in_array($salary?->status, ['approved', 'paid'], true)) {
                    return 'راتب هذا الشهر معتمد بالفعل، ارفع الطلب على شهر لاحق';
                }
                $salaries["{$row->year}-{$row->month}"] = $salary;
            }
            $rows->each->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);
            foreach ($salaries as $salary) {
                $payroll->recalculatePending($salary, "اعتماد طلب إضافة/خصم رقم {$adjustment->id}");
            }

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }
        $this->notifyOwner($adjustment, 'تم اعتماد الطلب');

        return back()->with('success', 'تم اعتماد الطلب وسيدخل في راتب الشهر');
    }

    public function reject(Request $request, SalaryAdjustmentRequest $adjustment): RedirectResponse
    {
        $this->authorizeHr($adjustment);
        $data = $request->validate(['rejection_reason' => 'required|string|max:500']);
        if (! $adjustment->canHrAct(Auth::user())) {
            return back()->with('error', $adjustment->awaitsManager() ? 'بانتظار موافقة المدير المباشر' : 'تم البت في الطلب');
        }
        $adjustment->group()->where('status', 'pending')->update(['status' => 'rejected', 'approved_by' => Auth::id(), 'approved_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
        $this->notifyOwner($adjustment, 'تم رفض الطلب');

        return back()->with('success', 'تم رفض الطلب');
    }

    /** يرحّل خصماً غير مدفوع إلى أول شهر مفتوح بعد آخر أقساطه. */
    public function postpone(SalaryAdjustmentRequest $adjustment, PayrollCalculationService $payroll): RedirectResponse
    {
        $this->authorizeHr($adjustment);
        abort_unless($adjustment->type === 'deduction', 404);

        [$ok, $message] = DB::transaction(function () use ($adjustment, $payroll) {
            $rows = $adjustment->group()->lockForUpdate()->get();
            $row = $rows->firstWhere('id', $adjustment->id);
            if ($row->status === 'rejected') {
                return [false, 'الطلب مرفوض'];
            }
            $source = $payroll->lockedSalary($row->user_id, $row->year, $row->month);
            if (in_array($source?->status, ['approved', 'paid'], true)) {
                return [false, 'راتب هذا الشهر معتمد بالفعل'];
            }
            $last = $rows->sortBy(fn ($r) => $r->year * 12 + $r->month)->last();
            $date = Carbon::create($last->year, $last->month, 1);
            do {
                $date->addMonth();
                $target = $payroll->lockedSalary($row->user_id, $date->year, $date->month);
            } while (in_array($target?->status, ['approved', 'paid'], true));

            $row->update([
                'original_month' => $row->original_month ?? $row->month, 'original_year' => $row->original_year ?? $row->year,
                'month' => $date->month, 'year' => $date->year,
            ]);
            if ($row->status === 'approved') {
                $payroll->recalculatePending($source, "ترحيل خصم رقم {$row->id}");
                $payroll->recalculatePending($target, "ترحيل خصم رقم {$row->id}");
            }

            return [true, "تم ترحيل الخصم إلى {$date->month}/{$date->year}"];
        });

        return back()->with($ok ? 'success' : 'error', $message);
    }

    private function authorizeHr(SalaryAdjustmentRequest $adjustment): void
    {
        $user = Auth::user();
        abort_if($user->isBarredFromOwnRequest($adjustment->user_id), 403, 'لا يمكنك اعتماد طلبك');
        abort_unless($user->canSeeSalaryOf($adjustment->user), 403);
    }

    /** من يحق رفع طلب له: نفسه ومرؤوسوه، ومن يرى كل الرواتب لأي موظف. */
    private function targets(User $user)
    {
        return User::query()
            ->where('tenant_id', $user->tenant_id)
            ->working()
            ->when(! $user->canSeeSalaryOf(), fn ($q) => $q->where(fn ($w) => $w->where('id', $user->id)->orWhere('manager_id', $user->id)));
    }

    private function notifyNext(SalaryAdjustmentRequest $row): void
    {
        $label = SalaryAdjustmentRequest::TYPES[$row->type];
        $row->notifyNextApprover('hr.salary_adjustment.approve', "طلب {$label} على الراتب", "طلب {$label} للموظف {$row->user?->name} بانتظار اعتمادك", self::URL);
    }

    private function notifyOwner(SalaryAdjustmentRequest $row, string $title): void
    {
        if ($row->user) {
            NotificationService::info($row->user, $title, 'طلب '.SalaryAdjustmentRequest::TYPES[$row->type]." على راتب {$row->month}/{$row->year}", self::URL, 'عرض');
        }
    }

    public function bulkApprove(Request $request, PayrollCalculationService $payroll): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, SalaryAdjustmentRequest::class, function (SalaryAdjustmentRequest $row) use ($payroll) {
            if ($row->canManagerAct(Auth::user())) {
                return $this->managerApprove($row);
            }
            $this->authorize('hr.salary_adjustment.approve');

            return $this->approve($row, $payroll);
        }, fn (SalaryAdjustmentRequest $row) => $row->group_id);
    }

    public function bulkReject(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, SalaryAdjustmentRequest::class, function (SalaryAdjustmentRequest $row) use ($request) {
            if ($row->canManagerAct(Auth::user())) {
                return $this->managerReject($request, $row);
            }
            $this->authorize('hr.salary_adjustment.approve');

            return $this->reject($request, $row);
        }, fn (SalaryAdjustmentRequest $row) => $row->group_id, done_label: 'تم رفض');
    }
}
