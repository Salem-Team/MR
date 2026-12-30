<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Department;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\HrTenantScopedCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DepartmentController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.departments.view');
        $query = Department::query();

        if ($request->has('search') && $request->get('search') !== '') {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active') && $request->get('is_active') !== '') {
            $query->where('is_active', $request->get('is_active') === '1');
        }

        $departments = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();

        $can = $this->crudCan($request, [
            'create' => 'hr.departments.create',
            'edit' => 'hr.departments.edit',
            'delete' => 'hr.departments.delete',
        ]);

        return Inertia::render('HR/Departments/Index', [
            'departments' => $departments,
            'filters' => $request->only(['search', 'is_active']),
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.departments.export');

        return StructuredListExportResponder::respond(
            $request,
            'departments',
            ['search', 'is_active'],
            'تقرير الأقسام',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(): InertiaResponse
    {
        $this->authorize('hr.departments.create');

        return Inertia::render('HR/Departments/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.departments.create');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:departments,code',
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:7',
            'icon' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        DB::transaction(fn () => Department::create($validated));

        HrTenantScopedCache::forgetDepartmentsList(HrTenantScopedCache::tenantIdFromRequest(request()));

        return redirect()
            ->route('hr.departments.index')
            ->with('success', 'تم إنشاء القسم بنجاح');
    }

    public function show(Department $department): InertiaResponse
    {
        $this->authorize('hr.departments.view');
        $department->load('users');

        return Inertia::render('HR/Departments/Show', [
            'department' => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
                'description' => $department->description,
                'color' => $department->color,
                'icon' => $department->icon,
                'is_active' => $department->is_active,
                'users_count' => $department->users()->count(),
                'created_at' => $department->created_at,
                'updated_at' => $department->updated_at,
            ],
        ]);
    }

    public function edit(Department $department): InertiaResponse
    {
        $this->authorize('hr.departments.edit');

        return Inertia::render('HR/Departments/Edit', [
            'department' => $department,
        ]);
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $this->authorize('hr.departments.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:departments,code,'.$department->id,
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:7',
            'icon' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        if (blank($validated['code'] ?? null)) {
            unset($validated['code']); // التعديل بكود فاضي يحتفظ بالكود الحالي
        }

        DB::transaction(fn () => $department->update($validated));

        HrTenantScopedCache::forgetDepartmentsList(
            isset($department->tenant_id) ? (int) $department->tenant_id : HrTenantScopedCache::tenantIdFromRequest(request())
        );

        return redirect()
            ->route('hr.departments.show', $department)
            ->with('success', 'تم تحديث القسم بنجاح');
    }

    public function destroy(Department $department): RedirectResponse
    {
        $this->authorize('hr.departments.delete');
        $tenantId = isset($department->tenant_id) ? (int) $department->tenant_id : HrTenantScopedCache::tenantIdFromRequest(request());
        DB::transaction(fn () => $department->delete());

        HrTenantScopedCache::forgetDepartmentsList($tenantId);

        return redirect()
            ->route('hr.departments.index')
            ->with('success', 'تم حذف القسم بنجاح');
    }
}
