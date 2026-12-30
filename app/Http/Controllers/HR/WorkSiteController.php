<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\DailyWorkSite;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class WorkSiteController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('HR/WorkSites/Index', $this->data());
    }

    public function data(): array
    {
        return [
            'sites' => WorkSite::withCount(['employees', 'extraEmployees'])->with('project:id,name,code')->orderBy('name')->get()
                ->each(fn (WorkSite $s) => $s->employees_count += $s->extra_employees_count),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'code']),
            'employees' => $this->employees()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_code']),
            'assignments' => DailyWorkSite::whereDate('date', '>=', today()->toDateString())->whereHas('user')
                ->with(['user:id,name,employee_code', 'workSite:id,name'])->orderBy('date')->get(),
            'today' => today()->toDateString(),
        ];
    }

    private function employees()
    {
        return User::where('tenant_id', auth()->user()->tenant_id)->whereIn('role', User::HR_EMPLOYEES_ROSTER_ROLES);
    }

    public function storeDaily(Request $request): RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;
        $data = $request->validateForm([
            'user_id' => ['required', 'integer', fn ($attribute, $value, $fail) => $this->employees()->whereKey($value)->exists() || $fail('الموظف غير موجود')],
            'work_site_id' => ['required', 'integer', Rule::exists('work_sites', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);

        $row = DailyWorkSite::where('user_id', $data['user_id'])->whereDate('date', $data['date'])->first() ?? new DailyWorkSite;
        $row->fill($data + ['tenant_id' => $tenantId])->save();

        return back()->with('success', 'تم تحديد لوكيشن اليوم');
    }

    public function destroyDaily(DailyWorkSite $dailyWorkSite): RedirectResponse
    {
        $dailyWorkSite->delete();

        return back()->with('success', 'تم حذف التحديد');
    }

    public function store(Request $request): RedirectResponse
    {
        WorkSite::create($this->validated($request));

        return back()->with('success', 'تم إضافة الموقع');
    }

    public function update(Request $request, WorkSite $workSite): RedirectResponse
    {
        $workSite->update($this->validated($request));

        return back()->with('success', 'تم تحديث الموقع');
    }

    public function destroy(WorkSite $workSite): RedirectResponse
    {
        // حذفه وعليه موظفون يلغي التحقق من موقعهم دون أن ينتبه أحد
        if ($workSite->employees()->exists() || $workSite->extraEmployees()->exists()) {
            return back()->with('error', 'الموقع محدد لموظفين. انقلهم إلى موقع آخر أولاً');
        }
        // وإلا يصبح يومه بلا موقع فيسجّل من أي مكان
        if (DailyWorkSite::where('work_site_id', $workSite->id)->whereDate('date', '>=', today()->toDateString())->exists()) {
            return back()->with('error', 'الموقع محدد لموظفين في «لوكيشن اليوم». احذف التحديد أولاً');
        }
        $workSite->delete();

        return back()->with('success', 'تم حذف الموقع');
    }

    private function validated(Request $request): array
    {
        return $request->validateForm([
            'name' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'radius' => 'required|integer|between:20,5000',
            'project_id' => ['nullable', 'integer', fn ($attribute, $value, $fail) => Project::whereKey($value)->exists() || $fail('المشروع غير موجود')],
        ]);
    }
}
