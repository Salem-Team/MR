<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Designation;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\HrTenantScopedCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DesignationController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        try {
            $this->authorize('hr.designations.view');
        } catch (\Throwable $e) {
            Log::warning('DesignationController index authorize failed', ['error' => $e->getMessage()]);

            return $this->designationIndexSafeFallback($request);
        }
        if (! Schema::hasTable('designations')) {
            return $this->designationIndexSafeFallback($request);
        }
        try {
            $query = Designation::query();

            if ($request->has('search') && $request->get('search') !== '') {
                $search = $request->get('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('name_ar', 'like', "%{$search}%");
                });
            }

            if ($request->has('level') && $request->get('level') !== '') {
                $query->where('level', $request->get('level'));
            }

            if ($request->has('is_active') && $request->get('is_active') !== '') {
                if ($request->get('is_active') === '1') {
                    $query->where('is_active', true);
                } elseif ($request->get('is_active') === '0') {
                    $query->where('is_active', false);
                }
            }

            $designations = $query->with('parent')->withCount('employees')->latest()->paginate($this->perPage($request, 15))->withQueryString();

            $levels = ['junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive'];
            $stats = [
                'total' => Designation::count(),
                'active' => Designation::where('is_active', true)->count(),
                'by_level' => collect($levels)->mapWithKeys(fn ($level) => [$level => Designation::where('level', $level)->count()])->all(),
            ];

            $can = $this->crudCan($request, [
                'create' => 'hr.designations.create',
                'edit' => 'hr.designations.edit',
                'delete' => 'hr.designations.delete',
            ]);

            return Inertia::render('HR/Designations/Index', [
                'designations' => $designations,
                'stats' => $stats,
                'filters' => $request->only(['search', 'level', 'is_active']),
                'can' => $can,
            ]);
        } catch (\Throwable $e) {
            Log::warning('DesignationController index failed', ['error' => $e->getMessage()]);

            return $this->designationIndexSafeFallback($request);
        }
    }

    private function designationIndexSafeFallback(Request $request): InertiaResponse
    {
        $can = ['create' => false, 'edit' => false, 'delete' => false];
        if ($request->user()) {
            $can = $this->crudCan($request, [
                'create' => 'hr.designations.create',
                'edit' => 'hr.designations.edit',
                'delete' => 'hr.designations.delete',
            ]);
        }

        return Inertia::render('HR/Designations/Index', [
            'designations' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15, 1),
            'stats' => ['total' => 0, 'active' => 0, 'by_level' => []],
            'filters' => $request->only(['search', 'level', 'is_active']),
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.designations.export');

        return StructuredListExportResponder::respond(
            $request,
            'designations',
            ['search', 'level', 'is_active'],
            'تقرير المسميات الوظيفية',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(): InertiaResponse
    {
        $this->authorize('hr.designations.create');

        return Inertia::render('HR/Designations/Create', [
            'designations' => Designation::select('id', 'name', 'name_ar')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.designations.create');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'level' => 'required|in:junior,mid,senior,lead,manager,director,executive',
            'parent_id' => 'nullable|exists:designations,id',
            'responsibilities' => 'nullable|array',
            'requirements' => 'nullable|array',
            'min_salary' => 'nullable|numeric|min:0',
            'max_salary' => 'nullable|numeric|min:0|gte:min_salary',
            'is_active' => 'boolean',
        ]);

        // Check for circular reference if parent_id is provided
        if ($validated['parent_id']) {
            $tempDesignation = new Designation;
            $tempDesignation->id = 0; // Temporary ID for checking
            if ($tempDesignation->wouldCreateCircularReference($validated['parent_id'])) {
                return redirect()
                    ->back()
                    ->withErrors(['parent_id' => 'Cannot create circular reference in designation hierarchy'])
                    ->withInput();
            }
        }

        Designation::create($validated);

        HrTenantScopedCache::forgetDesignationsList(HrTenantScopedCache::tenantIdFromRequest(request()));

        return redirect()
            ->route('hr.designations.index')
            ->with('success', 'تم إنشاء المسمى الوظيفي بنجاح');
    }

    public function show(Designation $designation): InertiaResponse
    {
        $this->authorize('hr.designations.view');
        $designation->load(['parent', 'children' => fn ($q) => $q->withCount('employees'), 'employees']);

        $children = $designation->children->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'name_ar' => $c->name_ar,
            'level' => $c->level,
            'employees_count' => $c->employees_count,
            'is_active' => $c->is_active,
        ]);

        return Inertia::render('HR/Designations/Show', [
            'designation' => [
                'id' => $designation->id,
                'name' => $designation->name,
                'name_ar' => $designation->name_ar,
                'description' => $designation->description,
                'level' => $designation->level,
                'parent' => $designation->parent ? [
                    'id' => $designation->parent->id,
                    'name' => $designation->parent->name,
                    'name_ar' => $designation->parent->name_ar,
                    'level' => $designation->parent->level,
                ] : null,
                'children' => $children,
                'min_salary' => $designation->min_salary,
                'max_salary' => $designation->max_salary,
                'is_active' => $designation->is_active,
                'employees_count' => $designation->employees()->count(),
                'created_at' => $designation->created_at,
            ],
            'levelOrder' => ['junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive'],
        ]);
    }

    public function edit(Designation $designation): InertiaResponse
    {
        $this->authorize('hr.designations.edit');

        return Inertia::render('HR/Designations/Edit', [
            'designation' => $designation,
            'designations' => Designation::where('id', '!=', $designation->id)->select('id', 'name', 'name_ar')->get(),
        ]);
    }

    public function update(Request $request, Designation $designation): RedirectResponse
    {
        $this->authorize('hr.designations.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'level' => 'required|in:junior,mid,senior,lead,manager,director,executive',
            'parent_id' => 'nullable|exists:designations,id|different:id',
            'responsibilities' => 'nullable|array',
            'requirements' => 'nullable|array',
            'min_salary' => 'nullable|numeric|min:0',
            'max_salary' => 'nullable|numeric|min:0|gte:min_salary',
            'is_active' => 'boolean',
        ]);

        // Check for circular reference if parent_id is being changed
        if (isset($validated['parent_id']) && $validated['parent_id'] != $designation->parent_id) {
            if ($designation->wouldCreateCircularReference($validated['parent_id'])) {
                return redirect()
                    ->back()
                    ->withErrors(['parent_id' => 'Cannot create circular reference in designation hierarchy'])
                    ->withInput();
            }
        }

        $designation->update($validated);

        HrTenantScopedCache::forgetDesignationsList(
            isset($designation->tenant_id) ? (int) $designation->tenant_id : HrTenantScopedCache::tenantIdFromRequest(request())
        );

        return redirect()
            ->route('hr.designations.show', $designation)
            ->with('success', 'تم تحديث المسمى الوظيفي بنجاح');
    }

    public function destroy(Designation $designation): RedirectResponse
    {
        $this->authorize('hr.designations.delete');
        // Check if designation can be deleted
        if (! $designation->canBeDeleted()) {
            return redirect()
                ->back()
                ->with('error', 'لا يمكن حذف مسمى وظيفي مرتبط بموظفين أو مسميات فرعية');
        }

        $tenantId = isset($designation->tenant_id) ? (int) $designation->tenant_id : HrTenantScopedCache::tenantIdFromRequest(request());
        $designation->delete();

        HrTenantScopedCache::forgetDesignationsList($tenantId);

        return redirect()
            ->route('hr.designations.index')
            ->with('success', 'تم حذف المسمى الوظيفي بنجاح');
    }
}
