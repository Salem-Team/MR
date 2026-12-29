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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** طلبات الإضافة والخصم على الراتب. المبالغ لا يراها إلا صاحبها ومديره ومن يرى راتبه. */
class SalaryAdjustmentController extends Controller
{
    private const URL = '/hr/salary-adjustments';

    public function index(): Response
    {
        $user = Auth::user();
        $approves = $user->hasPermission('hr.salary_adjustment.approve');

        $query = SalaryAdjustmentRequest::with(['user:id,name,manager_id', 'user.manager:id,name'])->latest('id');
        // canSeeSalaryOf(null) يعني: يرى رواتب الجميع
        if (! $user->canSeeSalaryOf()) {
            $query->ownOrTeamOf($user);
        }

        $requests = $query->paginate(20)->through(fn (SalaryAdjustmentRequest $r) => [
            'id' => $r->id,
            'user' => $r->user?->only(['id', 'name']),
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
        ]);

        return Inertia::render('HR/SalaryAdjustments/Index', [
            'requests' => $requests,
            'employees' => $this->targets($user)->orderBy('name')->get(['id', 'name']),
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
        ]);
        $target = $this->targets($user)->find($data['user_id']);
        abort_unless($target !== null, 403);

        $row = new SalaryAdjustmentRequest($data + ['created_by' => $user->id, 'status' => 'pending']);
        // المدير الذي يرفع الطلب لمرؤوسه وافق عليه ضمناً
        if ((int) $target->manager_id === (int) $user->id && (int) $target->id !== (int) $user->id) {
            $row->fill(['manager_approved_by' => $user->id, 'manager_approved_at' => now()]);
        }
        $row->save();
        $this->notifyNext($row);

        return back()->with('success', 'تم إرسال الطلب');
    }

    public function managerApprove(SalaryAdjustmentRequest $adjustment): RedirectResponse
    {
        if ($adjustment->status !== 'pending') {
            return back()->with('error', 'تم البت في الطلب');
        }
        abort_unless($adjustment->canManagerAct(Auth::user()), 403);
        $adjustment->managerApprove(Auth::user());
        $this->notifyNext($adjustment);

        return back()->with('success', 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية');
    }

    public function managerReject(Request $request, SalaryAdjustmentRequest $adjustment): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => 'required|string|max:500']);
        abort_unless($adjustment->canManagerAct(Auth::user()), 403);
        $adjustment->managerReject(Auth::user(), $data['rejection_reason']);
        $this->notifyOwner($adjustment, 'تم رفض الطلب من المدير المباشر');

        return back()->with('success', 'تم رفض الطلب');
    }

    public function approve(SalaryAdjustmentRequest $adjustment, PayrollCalculationService $payroll): RedirectResponse
    {
        $this->authorizeHr($adjustment);

        $error = DB::transaction(function () use ($adjustment, $payroll) {
            $row = SalaryAdjustmentRequest::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                return 'تم البت في الطلب';
            }
            if ($row->awaitsManager()) {
                return 'بانتظار موافقة المدير المباشر';
            }
            $salary = Salary::where('user_id', $row->user_id)->where('year', $row->year)->where('month', $row->month)
                ->lockForUpdate()->first();
            if (in_array($salary?->status, ['approved', 'paid'], true)) {
                return 'راتب هذا الشهر معتمد بالفعل، ارفع الطلب على شهر لاحق';
            }
            $row->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);
            if ($salary?->status === 'pending') {
                // خصم السلوك المحفوظ قد يكون مُدخلاً يدوياً فلا يُستبدل بالافتراضي
                $before = (float) $salary->net_salary;
                $misconduct = collect($salary->breakdown ?? [])->firstWhere('key', 'deduction_misconduct')['value'] ?? null;
                $payroll->applyToSalary($salary, $payroll->calculateForUser(
                    $row->user_id, $row->year, $row->month, overrideMisconduct: $misconduct === null ? null : (float) $misconduct,
                ));
                $salary->save();
                \App\Services\AuditService::log(Salary::class, $salary->id, 'updated', ['net_salary' => $before], ['net_salary' => (float) $salary->net_salary], "اعتماد طلب إضافة/خصم رقم {$row->id}");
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
        $adjustment->update(['status' => 'rejected', 'approved_by' => Auth::id(), 'approved_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
        $this->notifyOwner($adjustment, 'تم رفض الطلب');

        return back()->with('success', 'تم رفض الطلب');
    }

    private function authorizeHr(SalaryAdjustmentRequest $adjustment): void
    {
        $user = Auth::user();
        abort_if((int) $adjustment->user_id === (int) $user->id, 403, 'لا يمكنك اعتماد طلبك');
        abort_unless($user->canSeeSalaryOf($adjustment->user), 403);
    }

    /** من يحق رفع طلب له: نفسه ومرؤوسوه، ومن يرى كل الرواتب لأي موظف. */
    private function targets(User $user)
    {
        return User::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('status', 'active')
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
}
