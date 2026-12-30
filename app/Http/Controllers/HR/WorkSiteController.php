<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\WorkSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ];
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
