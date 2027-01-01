<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\MedicalInsurancePlan;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InsuranceController extends Controller
{
    public function index(Request $request, PayrollCalculationService $payroll): Response
    {
        $this->authorize('hr.employees.view');
        $auth = $request->user();
        $monthEnd = now()->endOfMonth();
        $plans = MedicalInsurancePlan::pluck('name', 'id');

        // shortcut: كل الموظفين في صفحة واحدة لأن الإجماليات عليهم كلهم؛ يُقسم لصفحات لو كبر العدد
        $rows = User::whereHrEmployeesRoster()
            ->where('status', '!=', 'terminated')
            ->when($auth->shouldScopeQueriesToBranch(), fn ($q) => $q->where('branch_id', $auth->branch_id))
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($auth, $payroll, $monthEnd, $plans) {
                $money = $auth->canSeeSalaryOf($u);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employee_code,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'social_insured' => (bool) $u->social_insured,
                    'social_insurance_number' => $u->social_insurance_number,
                    'wage' => $money && $u->social_insured ? (float) $u->social_insurable_wage : null,
                    'medical_insured' => (bool) $u->medical_insured,
                    'plan' => $u->medical_insured ? ($plans[$u->medical_plan_id] ?? null) : null,
                    'shares' => $money ? $payroll->insuranceShares($u, $monthEnd) : null,
                ];
            });

        $totals = null;
        if ($auth->canSeeSalaryOf()) {
            $totals = collect(['social_employee', 'social_employer', 'medical_employee', 'medical_employer', 'employee', 'employer'])
                ->mapWithKeys(fn ($key) => [$key => round($rows->sum("shares.{$key}"), 2)]);
        }

        return Inertia::render('HR/Insurance/Index', [
            'rows' => $rows,
            'totals' => $totals,
            'counts' => ['social' => $rows->where('social_insured', true)->count(), 'medical' => $rows->where('medical_insured', true)->count()],
        ]);
    }

    public function plans(): Response
    {
        return Inertia::render('SystemSettings/InsurancePlans', [
            'plans' => MedicalInsurancePlan::orderBy('name')->get(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        MedicalInsurancePlan::create($this->planData($request));

        return back()->with('success', 'تمت إضافة فئة التأمين الطبي');
    }

    public function updatePlan(Request $request, MedicalInsurancePlan $plan): RedirectResponse
    {
        $plan->update($this->planData($request));

        return back()->with('success', 'تم تحديث فئة التأمين الطبي');
    }

    public function destroyPlan(MedicalInsurancePlan $plan): RedirectResponse
    {
        if (User::where('medical_plan_id', $plan->id)->exists()) {
            return back()->with('error', 'لا يمكن حذف فئة مسجل عليها موظفون');
        }
        $plan->delete();

        return back()->with('success', 'تم حذف فئة التأمين الطبي');
    }

    private function planData(Request $request): array
    {
        return $request->validateForm([
            'name' => 'required|string|max:100',
            'monthly_cost' => 'required|numeric|min:0|max:1000000',
            'employee_share' => 'required|numeric|min:0|lte:monthly_cost',
        ], [], ['name' => 'اسم الفئة', 'monthly_cost' => 'التكلفة الشهرية', 'employee_share' => 'حصة الموظف']);
    }
}
