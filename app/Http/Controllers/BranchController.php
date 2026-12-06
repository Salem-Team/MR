<?php

namespace App\Http\Controllers;

use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\User;
use App\Support\Exports\StructuredListExportResponder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BranchController extends Controller
{
    use AuthorizesCrud;

    /**
     * Display a listing of branches
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('branches.view');
        $query = Branch::with('manager')->withCount(['users', 'clients']);
        $branchScopeId = $this->branchScopeId($request);
        if ($branchScopeId !== null) {
            $query->whereKey($branchScopeId);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        // Filter by active status
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active === '1');
        }

        $branches = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();

        $can = $this->crudCan($request, [
            'create' => 'branches.create',
            'edit' => 'branches.edit',
            'delete' => 'branches.delete',
        ]);
        if ($branchScopeId !== null) {
            $can['create'] = false;
            $can['delete'] = false;
        }

        return Inertia::render('Branches/Index', [
            'branches' => $branches,
            'filters' => $request->only(['search', 'is_active']),
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('branches.export');

        return StructuredListExportResponder::respond(
            $request,
            'branches',
            ['search', 'is_active'],
            'تقرير الفروع',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Show the form for creating a new branch
     */
    public function create(): InertiaResponse
    {
        $this->authorize('branches.create');
        if ((auth()->user()?->shouldScopeQueriesToBranch() ?? false) === true) {
            throw new AuthorizationException('مدير الفرع يمكنه إدارة فرعه فقط.');
        }
        // المدير: موظف أو أدمن أو سوبر أدمن فقط — استبعاد العملاء والشركاء
        $managers = User::where('status', 'active')
            ->whereNotIn('role', ['client', 'partner'])
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return Inertia::render('Branches/Create', [
            'managers' => $managers,
        ]);
    }

    /**
     * Store a newly created branch
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('branches.create');
        if ($this->branchScopeId($request) !== null) {
            throw new AuthorizationException('مدير الفرع يمكنه إدارة فرعه فقط.');
        }
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:branches,code',
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'manager_name' => 'nullable|string|max:255',
            'manager_id' => 'nullable|exists:users,id',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(fn () => Branch::create($validated));

        return redirect()
            ->route('branches.index')
            ->with('success', 'تم إنشاء الفرع بنجاح');
    }

    /**
     * Display the specified branch
     */
    public function show(Branch $branch): InertiaResponse
    {
        $this->authorize('branches.view');
        $this->ensureBranchScopedAccess(request(), $branch);
        $authUser = request()->user();
        $branch->load(['manager', 'users', 'custodies'])->loadCount(['users', 'custodies', 'clients']);

        $employees = $branch->users()
            ->whereHrEmployeesRoster()
            ->select('id', 'name', 'email', 'status', 'role')
            ->orderBy('name')
            ->get();

        $clients = $branch->clients()
            ->select('id', 'name', 'company', 'email', 'status')
            ->orderBy('name')
            ->get();

        return Inertia::render('Branches/Show', [
            'branch' => $branch,
            'employees' => $employees,
            'clients' => $clients,
            'can' => [
                'edit' => $authUser?->can('branches.edit') ?? false,
                'delete' => ($authUser?->can('branches.delete') ?? false) && ! $authUser?->shouldScopeQueriesToBranch(),
            ],
        ]);
    }

    /**
     * Show the form for editing the specified branch
     */
    public function edit(Branch $branch): InertiaResponse
    {
        $this->authorize('branches.edit');
        $this->ensureBranchScopedAccess(request(), $branch);
        // المدير: موظف أو أدمن أو سوبر أدمن فقط — استبعاد العملاء والشركاء
        $managers = User::where('status', 'active')
            ->whereNotIn('role', ['client', 'partner'])
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return Inertia::render('Branches/Edit', [
            'branch' => $branch,
            'managers' => $managers,
        ]);
    }

    /**
     * Update the specified branch
     */
    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('branches.edit');
        $this->ensureBranchScopedAccess($request, $branch);
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:branches,code,'.$branch->id,
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'manager_name' => 'nullable|string|max:255',
            'manager_id' => 'nullable|exists:users,id',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(fn () => $branch->update($validated));

        return redirect()
            ->route('branches.show', $branch)
            ->with('success', 'تم تحديث الفرع بنجاح');
    }

    /**
     * Remove the specified branch
     */
    public function destroy(Branch $branch): RedirectResponse
    {
        $this->authorize('branches.delete');
        $this->ensureBranchScopedAccess(request(), $branch);
        if ((auth()->user()?->shouldScopeQueriesToBranch() ?? false) === true) {
            throw new AuthorizationException('مدير الفرع يمكنه إدارة فرعه فقط.');
        }
        if ($branch->users()->count() > 0 || $branch->custodies()->count() > 0 || $branch->clients()->count() > 0) {
            return back()->with('error', 'لا يمكن حذف الفرع لأنه مرتبط ببيانات أخرى');
        }

        DB::transaction(fn () => $branch->delete());

        return redirect()
            ->route('branches.index')
            ->with('success', 'تم حذف الفرع بنجاح');
    }

    private function branchScopeId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user || ! $user->shouldScopeQueriesToBranch()) {
            return null;
        }

        return (int) $user->branch_id;
    }

    private function ensureBranchScopedAccess(Request $request, Branch $branch): void
    {
        $scopeId = $this->branchScopeId($request);
        if ($scopeId === null) {
            return;
        }
        if ((int) $branch->id !== $scopeId) {
            throw new AuthorizationException('لا يمكنك الوصول إلى فرع خارج نطاق صلاحياتك.');
        }
    }
}
