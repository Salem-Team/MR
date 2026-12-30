<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Penalty;
use App\Models\PenaltyType;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PenaltyController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $filters = $request->validate(['user_id' => 'nullable|integer', 'penalty_type_id' => 'nullable|integer']);

        return Inertia::render('HR/Penalties/Index', [
            'penalties' => Penalty::query()->with(['user', 'type', 'adjustment', 'creator'])
                ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
                ->when($filters['penalty_type_id'] ?? null, fn ($q, $id) => $q->where('penalty_type_id', $id))
                ->latest('penalty_date')->latest('id')
                ->paginate($this->perPage($request, 20))->withQueryString()
                ->through(fn (Penalty $p) => $p->toRow($user)),
            'types' => PenaltyType::query()->withCount('penalties')->orderBy('id')->get(),
            'employees' => $this->employees($user)->orderBy('name')->get(['id', 'name', 'employee_code']),
            'filters' => $filters,
            'can' => ['manage' => $user->can('hr.penalties.manage'), 'deduct' => $user->canSeeSalaryOf()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validateForm([
            'user_id' => ['required', 'integer', Rule::in($this->employees($actor)->pluck('id'))],
            'penalty_type_id' => ['required', 'integer', Rule::in(PenaltyType::query()->where('is_active', true)->pluck('id'))],
            'penalty_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'deduction' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $amount = (float) ($data['deduction'] ?? 0);
        if ($amount > 0 && ! $actor->canSeeSalaryOf()) {
            throw ValidationException::withMessages(['deduction' => 'الخصم لمن يرى رواتب الموظفين فقط']);
        }

        $penalty = DB::transaction(function () use ($data, $amount, $actor) {
            $penalty = Penalty::create(collect($data)->except('deduction')->all() + ['created_by' => $actor->id]);
            if ($amount > 0) {
                $month = $this->openSalaryMonth($penalty->user_id, $penalty->penalty_date);
                $adjustment = SalaryAdjustmentRequest::create([
                    'user_id' => $penalty->user_id, 'created_by' => $actor->id, 'type' => 'deduction', 'amount' => $amount,
                    'month' => $month->month, 'year' => $month->year, 'status' => 'pending',
                    'reason' => "عقوبة: {$penalty->type->name} - {$penalty->reason}",
                ]);
                // المدير المباشر الذي يوقّع العقوبة وافق على خصمها ضمناً
                if ((int) $penalty->user->manager_id === (int) $actor->id) {
                    $adjustment->managerApprove($actor);
                }
                $penalty->update(['salary_adjustment_request_id' => $adjustment->id]);
                $adjustment->notifyNextApprover('hr.salary_adjustment.approve', 'خصم عقوبة على الراتب',
                    "خصم عقوبة للموظف {$penalty->user->name} بانتظار اعتمادك", '/hr/salary-adjustments');
            }

            return $penalty;
        });
        rescue(fn () => NotificationService::warning($penalty->user, 'عقوبة في سجلك', "{$penalty->type->name}: {$penalty->reason}"));

        return back()->with('success', $amount > 0 ? 'تم تسجيل العقوبة وإرسال الخصم للاعتماد' : 'تم تسجيل العقوبة');
    }

    public function destroy(Request $request, Penalty $penalty): RedirectResponse
    {
        abort_if((int) $penalty->user_id === (int) $request->user()->id, 403, 'لا يمكنك حذف عقوبتك');

        $error = DB::transaction(function () use ($penalty, $request) {
            $adjustment = SalaryAdjustmentRequest::query()->lockForUpdate()->find($penalty->salary_adjustment_request_id);
            if ($adjustment?->status === 'approved') {
                return 'خصم هذه العقوبة معتمد على الراتب، فلا يمكن حذفها';
            }
            if ($adjustment?->status === 'pending') {
                $adjustment->update(['status' => 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'rejection_reason' => 'أُلغيت العقوبة']);
            }
            $penalty->delete();

            return null;
        });

        return $error ? back()->with('error', $error) : back()->with('success', 'تم حذف العقوبة');
    }

    public function storeType(Request $request): RedirectResponse
    {
        PenaltyType::create($this->validatedType($request));

        return back()->with('success', 'تم إضافة نوع العقوبة');
    }

    public function updateType(Request $request, PenaltyType $type): RedirectResponse
    {
        $type->update($this->validatedType($request, $type));

        return back()->with('success', 'تم تحديث نوع العقوبة');
    }

    public function destroyType(PenaltyType $type): RedirectResponse
    {
        if ($type->penalties()->withTrashed()->exists()) {
            return back()->with('error', 'النوع مستخدم في عقوبات مسجلة. أوقفه بدلاً من حذفه');
        }
        $type->delete();

        return back()->with('success', 'تم حذف نوع العقوبة');
    }

    /** أول شهر من تاريخ العقوبة لم يُعتمد راتبه بعد. */
    private function openSalaryMonth(int $userId, Carbon $from): Carbon
    {
        $month = $from->copy()->startOfMonth();
        while (Salary::where('user_id', $userId)->where('year', $month->year)->where('month', $month->month)->whereIn('status', ['approved', 'paid'])->exists()) {
            $month->addMonth();
        }

        return $month;
    }

    /** لا يوقّع أحد عقوبة على نفسه. */
    private function employees(User $actor)
    {
        return User::query()->where('tenant_id', $actor->tenant_id)->where('status', 'active')
            ->where('role', '!=', 'client')->whereKeyNot($actor->id);
    }

    private function validatedType(Request $request, ?PenaltyType $type = null): array
    {
        return $request->validateForm([
            'name' => ['required', 'string', 'max:255', Rule::unique('penalty_types')->where('tenant_id', $request->user()->tenant_id)->ignore($type?->id)],
            'default_deduction' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['required', 'boolean'],
        ], ['name.unique' => 'هذا النوع موجود']);
    }
}
