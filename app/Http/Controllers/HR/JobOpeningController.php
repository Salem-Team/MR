<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\JobOpening;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class JobOpeningController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.recruitment.view');

        return Inertia::render('HR/Recruitment/Openings', $this->data($request));
    }

    public function data(Request $request): array
    {
        return [
            'openings' => JobOpening::query()
                ->with(['department:id,name', 'designation:id,name'])
                ->withCount('applicants')
                ->latest('id')
                ->paginate($this->perPage($request, 15))
                ->withQueryString(),
            'departments' => Department::active()->orderBy('name')->get(['id', 'name']),
            'designations' => Designation::active()->orderBy('name')->get(['id', 'name']),
            'can' => ['manage' => $request->user()->can('hr.recruitment.manage')],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.recruitment.manage');
        JobOpening::create($this->validated($request));

        return back()->with('success', 'تم إضافة الوظيفة المطلوبة');
    }

    public function update(Request $request, JobOpening $opening): RedirectResponse
    {
        $this->authorize('hr.recruitment.manage');
        $opening->update($this->validated($request));

        return back()->with('success', 'تم تحديث الوظيفة');
    }

    private function validated(Request $request): array
    {
        $tenantId = $request->user()->tenant_id;

        return $request->validateForm([
            'title' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenantId)],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')->where('tenant_id', $tenantId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(JobOpening::STATUSES)],
        ]);
    }
}
