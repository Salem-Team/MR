<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesRbacDefinitionChanges;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PermissionRegistryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RoleController extends Controller
{
    use AuthorizesRbacDefinitionChanges;

    /**
     * Display a listing of roles
     */
    public function index(): InertiaResponse
    {
        $activePermissionsTotal = Permission::query()
            ->inSubscription()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->count();

        $roles = Role::query()
            ->with(['permissions' => fn ($q) => $q->inSubscription()->select(['permissions.id', 'name', 'name_ar', 'slug', 'module'])])
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'name_ar' => $role->name_ar,
                'slug' => $role->slug,
                'description' => $role->description,
                'description_ar' => $role->description_ar,
                'is_system' => $role->is_system,
                'is_active' => $role->is_active,
                'users_count' => $role->users_count,
                // السوبر أدمن يملك ضمنياً كل الصلاحيات النشطة بغض النظر عن الـ pivot
                'permissions_count' => $role->slug === 'superadmin' ? $activePermissionsTotal : $role->permissions->count(),
                'permissions' => $role->permissions->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                    'slug' => $p->slug,
                    'module' => $p->module,
                ]),
            ]);

        $users = User::query()
            ->select(['id', 'name', 'email', 'profile_picture', 'status', 'role', 'permissions', 'branch_id'])
            ->with([
                'roles:roles.id,name,name_ar,slug',
                'branch:id,name',
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'profile_picture' => $user->profile_picture,
                'status' => $user->status,
                'role' => $user->role,
                'branch_name' => $user->branch?->name,
                'roles' => $user->roles->map(fn ($r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'name_ar' => $r->name_ar,
                    'slug' => $r->slug,
                ]),
                'direct_permissions_count' => is_array($user->permissions) ? count($user->permissions) : 0,
            ]);

        $permissionsByModule = Permission::query()
            ->inSubscription()
            ->where('is_active', true)
            // الذكاء الاصطناعي وواجهة البرمجة ليست صلاحيات للعرض في المصفوفة (تبقى في قاعدة البيانات)
            ->whereNotIn('module', ['ai_brain', 'api'])
            ->where('slug', 'not like', '%ai_brain%')
            ->orderBy('module')
            ->orderBy('slug')
            ->get(['id', 'name', 'name_ar', 'slug', 'module'])
            ->groupBy('module');

        return Inertia::render('pages/apps/roles/index', [
            'roles' => $roles,
            'users' => $users,
            'permissionsByModule' => $permissionsByModule,
            'activity' => request()->user()->can('audit_logs.view') ? $this->roleActivity() : null,
        ]);
    }

    /**
     * Latest audit entries about roles (definition, matrix, user assignment).
     * shortcut: last 200 across all roles, query per role if history gets long.
     */
    private function roleActivity(): \Illuminate\Support\Collection
    {
        return AuditLog::query()
            ->where(fn ($q) => $q->whereIn('model_type', ['role', 'role_permission'])
                ->orWhereIn('action', ['role_assigned', 'role_removed']))
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'role_id' => (int) ($log->model_type === 'user' ? ($log->new_values['role_id'] ?? 0) : $log->model_id),
                'description' => $log->description,
                'user_name' => $log->user_name,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);
    }

    /**
     * Show the form for creating a new role.
     * Query param: clone_from=role_id to pre-fill permissions from that role.
     */
    public function create(): InertiaResponse|JsonResponse
    {
        $this->authorizeRbacDefinitionsMutation(request()->user());

        $permissions = Permission::where('is_active', true)
            ->inSubscription()
            ->orderBy('module')
            ->orderBy('slug')
            ->get()
            ->groupBy('module')
            ->map(function ($perms, $module) {
                return $perms->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                    'slug' => $p->slug,
                    'module' => $p->module,
                    'action' => \Illuminate\Support\Str::afterLast($p->slug, '.'),
                ]);
            });

        $cloneFromRoleId = request()->integer('clone_from', 0);
        $initialPermissionIds = [];
        $cloneFromRole = null;
        if ($cloneFromRoleId > 0) {
            $cloneFromRole = Role::find($cloneFromRoleId);
            if ($cloneFromRole) {
                $initialPermissionIds = $cloneFromRole->permissions()->pluck('permissions.id')->toArray();
            }
        }

        $payload = [
            'permissions' => $permissions,
            'initial_permission_ids' => $initialPermissionIds,
            'clone_from_role' => $cloneFromRole ? [
                'id' => $cloneFromRole->id,
                'name' => $cloneFromRole->name,
                'name_ar' => $cloneFromRole->name_ar,
                'slug' => $cloneFromRole->slug,
            ] : null,
        ];

        if ((request()->expectsJson() || request()->wantsJson() || request()->ajax()) && ! request()->hasHeader('X-Inertia')) {
            return response()->json($payload);
        }

        return Inertia::render('pages/apps/roles/create', $payload);
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('settings.roles.manage');
        $this->authorizeRbacDefinitionsMutation($request->user());

        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:roles,slug',
            'description' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'is_active' => 'boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        DB::beginTransaction();
        try {
            $role = Role::create([
                'name' => $validated['name'],
                'name_ar' => $validated['name_ar'] ?? null,
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'description_ar' => $validated['description_ar'] ?? null,
                'is_system' => false,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($validated['permissions'])) {
                $role->assignPermissions($validated['permissions']);
            }

            DB::commit();
            AuditService::logRoleCreated($role->id, [
                'name' => $role->name,
                'slug' => $role->slug,
            ]);

            return redirect()
                ->route('roles.index')
                ->with('success', 'تم إنشاء الدور بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء إنشاء الدور: '.$e->getMessage()]);
        }
    }

    /**
     * Display the specified role
     */
    public function show(Role $role): InertiaResponse
    {
        $role->load(['permissions' => fn ($q) => $q->inSubscription(), 'users']);

        $permissions = Permission::where('is_active', true)
            ->inSubscription()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module')
            ->map(function ($perms, $module) use ($role) {
                return $perms->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                    'slug' => $p->slug,
                    'module' => $p->module,
                    'has_permission' => $role->slug === 'superadmin'
                        || $role->permissions->contains('id', $p->id),
                ]);
            });

        return Inertia::render('pages/apps/roles/show', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'name_ar' => $role->name_ar,
                'slug' => $role->slug,
                'description' => $role->description,
                'description_ar' => $role->description_ar,
                'is_system' => $role->is_system,
                'is_active' => $role->is_active,
                'users_count' => $role->users->count(),
                'permissions_count' => $role->permissions->count(),
                'users' => $role->users->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                ]),
            ],
            'permissions' => $permissions,
        ]);
    }

    /**
     * Show the form for editing the specified role
     */
    public function edit(Role $role): InertiaResponse|JsonResponse
    {
        $this->authorizeRbacDefinitionsMutation(request()->user());

        $role->load('permissions');

        $permissions = Permission::where('is_active', true)
            ->inSubscription()
            ->orderBy('module')
            ->orderBy('slug')
            ->get()
            ->groupBy('module')
            ->map(function ($perms, $module) use ($role) {
                return $perms->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                    'slug' => $p->slug,
                    'module' => $p->module,
                    'action' => \Illuminate\Support\Str::afterLast($p->slug, '.'),
                    'has_permission' => $role->slug === 'superadmin'
                        || $role->permissions->contains('id', $p->id),
                ]);
            });

        $roleData = [
            'id' => $role->id,
            'name' => $role->name,
            'name_ar' => $role->name_ar,
            'slug' => $role->slug,
            'description' => $role->description,
            'description_ar' => $role->description_ar,
            'is_active' => $role->is_active,
            'is_system' => $role->is_system,
        ];

        // If AJAX/JSON request, return JSON (but not for Inertia requests)
        if ((request()->expectsJson() || request()->wantsJson() || request()->ajax()) && ! request()->hasHeader('X-Inertia')) {
            return response()->json([
                'role' => $roleData,
                'permissions' => $permissions,
            ]);
        }

        return Inertia::render('pages/apps/roles/edit', [
            'role' => $roleData,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('settings.roles.manage');
        $this->authorizeRbacDefinitionsMutation($request->user());

        // Prevent editing system roles
        if ($role->is_system && ! auth()->user()->isSuperAdmin()) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'لا يمكن تعديل الأدوار النظامية']);
        }

        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'slug' => ['required', 'string', 'max:255', Rule::unique('roles')->ignore($role->id)],
            'description' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'is_active' => 'boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        DB::beginTransaction();
        try {
            $oldRole = ['name' => $role->name, 'slug' => $role->slug];
            $role->update([
                'name' => $validated['name'],
                'name_ar' => $validated['name_ar'] ?? null,
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'description_ar' => $validated['description_ar'] ?? null,
                'is_active' => $validated['is_active'] ?? $role->is_active,
            ]);

            // Superadmin must always own every active permission in the DB: form posts can truncate
            // (e.g. PHP max_input_vars) and would otherwise shrink the pivot.
            if ($role->slug === 'superadmin') {
                PermissionRegistryService::grantSuperAdminAllActivePermissions();
            } elseif (isset($validated['permissions'])) {
                $role->assignPermissions($validated['permissions']);
            }

            if ($role->slug === 'superadmin' || isset($validated['permissions'])) {
                \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();
            }

            DB::commit();
            AuditService::logRoleUpdated($role->id, $oldRole, ['name' => $role->name, 'slug' => $role->slug]);

            return redirect()
                ->route('roles.index')
                ->with('success', 'تم تحديث الدور بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء تحديث الدور: '.$e->getMessage()]);
        }
    }

    /**
     * Remove the specified role
     */
    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('settings.roles.manage');
        $this->authorizeRbacDefinitionsMutation(request()->user());

        // Prevent deleting system roles
        if ($role->is_system) {
            return redirect()
                ->back()
                ->with('error', 'لا يمكن حذف الأدوار النظامية');
        }

        // Check if role has users
        if ($role->users()->count() > 0) {
            return redirect()
                ->back()
                ->with('error', 'لا يمكن حذف الدور لأنه مرتبط بمستخدمين');
        }

        $title = $role->designation;
        if ($title && ! $title->canBeDeleted()) {
            return redirect()
                ->back()
                ->with('error', 'لا يمكن حذف الدور لأن المسمى الوظيفي المرتبط به مرتبط بموظفين أو مسميات فرعية');
        }

        DB::beginTransaction();
        try {
            $roleName = $role->name;
            $roleId = $role->id;
            $role->clearUsersPermissionCache();
            $role->permissions()->detach();
            $role->delete();
            \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();

            DB::commit();
            AuditService::logRoleDeleted($roleId, $roleName);

            return redirect()
                ->route('roles.index')
                ->with('success', 'تم حذف الدور بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء حذف الدور: '.$e->getMessage()]);
        }
    }

    /**
     * Duplicate an existing role (copy name + permissions, new slug).
     */
    public function duplicate(Role $role): RedirectResponse
    {
        $this->authorize('settings.roles.manage');
        $this->authorizeRbacDefinitionsMutation(request()->user());

        if ($role->is_system) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'لا يمكن نسخ الأدوار النظامية']);
        }

        DB::beginTransaction();
        try {
            $newName = $role->name.' (نسخة)';
            $newSlug = $role->slug.'-copy-'.substr(uniqid(), -5);
            $newRole = Role::create([
                'name' => $newName,
                'name_ar' => ($role->name_ar ?: $role->name).' (نسخة)',
                'slug' => $newSlug,
                'description' => $role->description,
                'description_ar' => $role->description_ar,
                'is_system' => false,
                'is_active' => true,
            ]);
            $newRole->assignPermissions($role->permissions->pluck('id')->toArray());
            DB::commit();

            return redirect()
                ->route('roles.edit', $newRole)
                ->with('success', 'تم إنشاء نسخة من الدور بنجاح. يمكنك تعديل الاسم والمعرف.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء نسخ الدور: '.$e->getMessage()]);
        }
    }

    /**
     * Assign role to user
     */
    public function assignToUser(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('settings.roles.edit');

        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
        ]);

        \App\Services\Security\RbacEscalationGuard::assertCanAssignRole($request->user(), $role);

        $user = User::findOrFail($validated['user_id']);

        if ($user->roles()->where('roles.id', $role->id)->exists()) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'المستخدم لديه هذا الدور بالفعل']);
        }

        $user->assignRole($role->id);
        \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($user->id);
        AuditService::logRoleAssigned($user, $role->id, $role->name);

        return redirect()
            ->back()
            ->with('success', 'تم تعيين الدور للمستخدم بنجاح');
    }

    /**
     * Remove role from user
     */
    public function removeFromUser(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('settings.roles.edit');

        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::findOrFail($validated['user_id']);

        // Prevent removing system roles from users if it's their only role
        if ($role->is_system && $user->roles()->count() === 1) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'لا يمكن إزالة الدور النظامي الوحيد للمستخدم']);
        }

        $user->removeRole($role->id);
        \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($user->id);
        AuditService::logRoleRemoved($user, $role->id, $role->name);

        return redirect()
            ->back()
            ->with('success', 'تم إزالة الدور من المستخدم بنجاح');
    }
}
