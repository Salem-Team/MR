<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\OvertimeRequest;
use App\Models\Salary;
use App\Services\HR\OvertimeService;
use App\Services\HR\PayrollCalculationService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** اعتماد الإضافي الشهري. السعر والمبلغ لا يراهما إلا صاحب الطلب ومن يرى راتبه. */
class OvertimeController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    private const URL = '/hr/overtime';

    public function index(): Response
    {
        $user = Auth::user();
        $approves = $user->hasPermission('hr.overtime.approve');

        $query = OvertimeRequest::with(['user:id,name,email,phone,employee_code,manager_id','user.manager:id,name'])
            ->orderByDesc('year')->orderByDesc('month')->orderBy('user_id');
        if (! $user->canSeeSalaryOf()) {
            $query->ownOrTeamOf($user);
        }

        $requests = $query->paginate(20)->through(function (OvertimeRequest $r) use ($user, $approves) {
            $sees = $user->canSeeSalaryOf($r->user);

            return [
                'id' => $r->id,
                'user' => $r->user?->only(['id', 'name', 'email', 'phone', 'employee_code']),
                'month' => $r->month,
                'year' => $r->year,
                'minutes' => $r->minutes,
                'hour_rate' => $sees ? (float) $r->hour_rate : null,
                'amount' => $sees ? (float) $r->amount : null,
                'status' => $r->status,
                'awaits_manager' => $r->awaitsManager(),
                'rejection_reason' => $r->rejection_reason,
                'can_manager_act' => $r->canManagerAct($user),
                'can_hr_act' => $approves && $sees && $r->canHrAct($user),
            ];
        });

        return Inertia::render('HR/Overtime/Index', [
            'requests' => $requests,
            'can' => ['generate' => $approves && $user->canSeeSalaryOf()],
        ]);
    }

    public function generate(Request $request, OvertimeService $service): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canSeeSalaryOf(), 403);
        $data = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
        ]);
        if (now()->lt(Carbon::create($data['year'], $data['month'], 1)->endOfMonth()->startOfDay())) {
            return back()->with('error', 'الشهر لم ينته بعد');
        }

        $created = $service->generate((int) $user->tenant_id, (int) $data['year'], (int) $data['month']);
        foreach ($created as $row) {
            $this->notifyNext($row);
        }

        return back()->with('success', 'تم تجميع الإضافي، طلبات جديدة: '.count($created));
    }

    public function managerApprove(OvertimeRequest $overtime): RedirectResponse
    {
        if ($overtime->status !== 'pending') {
            return back()->with('error', 'تم البت في الطلب');
        }
        abort_unless($overtime->canManagerAct(Auth::user()), 403);
        $overtime->managerApprove(Auth::user());
        $this->notifyNext($overtime);

        return back()->with('success', 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية');
    }

    public function managerReject(Request $request, OvertimeRequest $overtime, PayrollCalculationService $payroll): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => 'required|string|max:500']);
        abort_unless($overtime->canManagerAct(Auth::user()), 403);
        DB::transaction(function () use ($overtime, $data, $payroll) {
            $overtime->managerReject(Auth::user(), $data['rejection_reason']);
            $this->recalculate($this->lockedSalary($overtime), $payroll);
        });
        $this->notifyOwner($overtime, 'تم رفض الإضافي من المدير المباشر');

        return back()->with('success', 'تم رفض الطلب');
    }

    public function approve(OvertimeRequest $overtime, PayrollCalculationService $payroll): RedirectResponse
    {
        $this->authorizeHr($overtime);

        $error = DB::transaction(function () use ($overtime, $payroll) {
            $row = OvertimeRequest::whereKey($overtime->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                return 'تم البت في الطلب';
            }
            if ($row->awaitsManager()) {
                return 'بانتظار موافقة المدير المباشر';
            }
            $salary = $this->lockedSalary($row);
            if (in_array($salary?->status, ['approved', 'paid'], true)) {
                return 'راتب هذا الشهر معتمد بالفعل';
            }
            $row->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);
            $this->recalculate($salary, $payroll);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }
        $this->notifyOwner($overtime, 'تم اعتماد الإضافي');

        return back()->with('success', 'تم اعتماد الإضافي وسيدخل في راتب الشهر');
    }

    public function reject(Request $request, OvertimeRequest $overtime, PayrollCalculationService $payroll): RedirectResponse
    {
        $this->authorizeHr($overtime);
        $data = $request->validate(['rejection_reason' => 'required|string|max:500']);
        if (! $overtime->canHrAct(Auth::user())) {
            return back()->with('error', $overtime->awaitsManager() ? 'بانتظار موافقة المدير المباشر' : 'تم البت في الطلب');
        }
        DB::transaction(function () use ($overtime, $data, $payroll) {
            $overtime->update(['status' => 'rejected', 'approved_by' => Auth::id(), 'approved_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
            $this->recalculate($this->lockedSalary($overtime), $payroll);
        });
        $this->notifyOwner($overtime, 'تم رفض الإضافي');

        return back()->with('success', 'تم رفض الطلب');
    }

    private function lockedSalary(OvertimeRequest $row): ?Salary
    {
        return Salary::where('user_id', $row->user_id)->where('year', $row->year)->where('month', $row->month)->lockForUpdate()->first();
    }

    private function recalculate(?Salary $salary, PayrollCalculationService $payroll): void
    {
        if ($salary?->status !== 'pending') {
            return;
        }
        // خصم السلوك المحفوظ قد يكون مُدخلاً يدوياً فلا يُستبدل بالافتراضي
        $misconduct = collect($salary->breakdown ?? [])->firstWhere('key', 'deduction_misconduct')['value'] ?? null;
        $payroll->applyToSalary($salary, $payroll->calculateForUser(
            $salary->user_id, $salary->year, $salary->month, overrideMisconduct: $misconduct === null ? null : (float) $misconduct,
        ));
        $salary->save();
    }

    private function authorizeHr(OvertimeRequest $overtime): void
    {
        $user = Auth::user();
        abort_if($user->isBarredFromOwnRequest($overtime->user_id), 403, 'لا يمكنك اعتماد طلبك');
        abort_unless($user->canSeeSalaryOf($overtime->user), 403);
    }

    private function notifyNext(OvertimeRequest $row): void
    {
        $row->notifyNextApprover('hr.overtime.approve', 'ساعات إضافية', "إضافي {$row->month}/{$row->year} للموظف {$row->user?->name} بانتظار اعتمادك", self::URL);
    }

    private function notifyOwner(OvertimeRequest $row, string $title): void
    {
        if ($row->user) {
            NotificationService::info($row->user, $title, "الساعات الإضافية لشهر {$row->month}/{$row->year}", self::URL, 'عرض');
        }
    }

    public function bulkApprove(Request $request, PayrollCalculationService $payroll): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, OvertimeRequest::class, function (OvertimeRequest $row) use ($payroll) {
            if ($row->canManagerAct(Auth::user())) {
                return $this->managerApprove($row);
            }
            $this->authorize('hr.overtime.approve');

            return $this->approve($row, $payroll);
        });
    }

    public function bulkReject(Request $request, PayrollCalculationService $payroll): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, OvertimeRequest::class, function (OvertimeRequest $row) use ($request, $payroll) {
            if ($row->canManagerAct(Auth::user())) {
                return $this->managerReject($request, $row, $payroll);
            }
            $this->authorize('hr.overtime.approve');

            return $this->reject($request, $row, $payroll);
        }, done_label: 'تم رفض');
    }
}
