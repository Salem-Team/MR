<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesRbacDefinitionChanges;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PermissionController extends Controller
{
    use AuthorizesRbacDefinitionChanges;

    /**
     * Permissions Management Dashboard — central entry for roles, permissions, matrix, audit.
     */
    public function dashboard(): InertiaResponse
    {
        $this->authorize('settings.permissions.view');

        $rolesCount = Role::where('is_active', true)->count();
        $permissionsCount = Permission::where('is_active', true)->count();

        return Inertia::render('pages/apps/permissions/dashboard', [
            'rolesCount' => $rolesCount,
            'permissionsCount' => $permissionsCount,
        ]);
    }

    /**
     * Display a listing of permissions
     */
    public function index(): InertiaResponse
    {
        $permissions = Permission::with('roles')
            ->where('is_active', true)
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module')
            ->map(function ($perms, $module) {
                return $perms->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                    'slug' => $p->slug,
                    'module' => $p->module,
                    'description' => $p->description,
                    'description_ar' => $p->description_ar,
                    'roles_count' => $p->roles->count(),
                ]);
            });

        $roles = Role::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'name_ar' => $r->name_ar,
                'slug' => $r->slug,
            ]);

        return Inertia::render('pages/apps/permissions/index', [
            'permissions' => $permissions,
            'roles' => $roles,
        ]);
    }

    /**
     * Permission matrix: roles × permissions (for admin overview).
     */
    public function matrix(): InertiaResponse
    {
        try {
            $allActivePermissionIds = Permission::query()
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->pluck('id')
                ->values()
                ->all();

            $roles = Role::with('permissions')
                ->where('is_active', true)
                ->orderBy('is_system', 'desc')
                ->orderBy('name')
                ->get()
                ->map(fn (Role $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'name_ar' => $r->name_ar,
                    'slug' => $r->slug,
                    'is_system' => $r->is_system,
                    // السوبر أدمن يُمنح سياسياً كل الصلاحيات النشطة؛ العرض والـ pivot يطابقان القائمة الكاملة
                    'permission_ids' => $r->slug === 'superadmin'
                        ? $allActivePermissionIds
                        : $r->permissions->pluck('id')->toArray(),
                ]);

            $permissionsByModule = Permission::where('is_active', true)
                ->orderBy('module')
                ->orderBy('slug')
                ->get()
                ->groupBy('module')
                ->map(fn ($perms) => $perms->map(fn ($p) => [
                    'id' => $p->id,
                    'slug' => $p->slug,
                    'name' => $p->name,
                    'name_ar' => $p->name_ar,
                ])->values()->toArray())
                ->toArray();

            return Inertia::render('pages/apps/permissions/matrix', [
                'roles' => $roles,
                'permissionsByModule' => $permissionsByModule,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Permissions matrix failed', ['error' => $e->getMessage()]);

            return Inertia::render('pages/apps/permissions/matrix', [
                'roles' => [],
                'permissionsByModule' => [],
            ]);
        }
    }

    /**
     * Store a newly created permission
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('settings.permissions.manage');
        $this->authorizeRbacDefinitionsMutation($request->user());

        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'slug' => 'required|string|max:255|unique:permissions,slug',
            'module' => 'required|string|max:255',
            'description' => 'nullable|string',
            'description_ar' => 'nullable|string',
        ]);

        try {
            $permission = Permission::create([
                'name' => $validated['name'],
                'name_ar' => $validated['name_ar'] ?? null,
                'slug' => $validated['slug'],
                'module' => $validated['module'],
                'description' => $validated['description'] ?? null,
                'description_ar' => $validated['description_ar'] ?? null,
                'is_active' => true,
            ]);
            Cache::forget('app_permission_slugs');
            RbacCacheService::bumpVersion();
            \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();
            AuditService::logPermissionCreated($permission->id, [
                'name' => $permission->name,
                'slug' => $permission->slug,
                'module' => $permission->module,
            ]);

            PermissionRegistryService::ensureSuperAdminHasPermission($permission);

            return redirect()
                ->route('permissions.index')
                ->with('success', 'تم إنشاء الصلاحية بنجاح');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء إنشاء الصلاحية: '.$e->getMessage()]);
        }
    }

    /**
     * Update the specified permission
     */
    public function update(Request $request, Permission $permission): RedirectResponse
    {
        $this->authorize('settings.permissions.manage');
        $this->authorizeRbacDefinitionsMutation($request->user());

        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'slug' => 'required|string|max:255|unique:permissions,slug,'.$permission->id,
            'module' => 'required|string|max:255',
            'description' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        try {
            $old = $permission->only(['name', 'slug', 'module']);
            $permission->update($validated);
            Cache::forget('app_permission_slugs');
            RbacCacheService::bumpVersion();
            \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();
            AuditService::logPermissionUpdated($permission->id, $old, $permission->only(['name', 'slug', 'module']));

            return redirect()
                ->route('permissions.index')
                ->with('success', 'تم تحديث الصلاحية بنجاح');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'حدث خطأ أثناء تحديث الصلاحية: '.$e->getMessage()]);
        }
    }

    /**
     * Remove the specified permission
     */
    public function destroy(Permission $permission): RedirectResponse
    {
        $this->authorize('settings.permissions.manage');
        $this->authorizeRbacDefinitionsMutation(request()->user());

        try {
            $permId = $permission->id;
            $permSlug = $permission->slug;
            $permission->roles()->detach();
            $permission->delete();
            Cache::forget('app_permission_slugs');
            RbacCacheService::bumpVersion();
            \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();
            AuditService::logPermissionDeleted($permId, $permSlug);

            return redirect()
                ->route('permissions.index')
                ->with('success', 'تم حذف الصلاحية بنجاح');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'حدث خطأ أثناء حذف الصلاحية: '.$e->getMessage());
        }
    }

    /**
     * Toggle a permission on a role (for permission matrix UI). Updates DB in real time.
     * Requires settings.permissions.manage.
     */
    public function toggleRolePermission(Request $request): JsonResponse
    {
        $this->authorize('settings.permissions.manage');
        $this->authorizeRbacDefinitionsMutation($request->user());

        $validated = $request->validateForm([
            'role_id' => 'required|exists:roles,id',
            'permission_id' => 'required|exists:permissions,id',
            'granted' => 'required|boolean',
        ]);

        $role = Role::findOrFail($validated['role_id']);
        $permission = Permission::findOrFail($validated['permission_id']);
        $granted = (bool) $validated['granted'];

        if ($role->is_system && in_array($role->slug, ['superadmin'], true)) {
            return response()->json(['message' => 'لا يمكن تعديل صلاحيات دور المدير العام.'], 422);
        }

        if ($granted) {
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        } else {
            $role->permissions()->detach($permission->id);
        }

        $role->clearUsersPermissionCache();
        \App\Http\Middleware\HandleInertiaRequests::forgetAllAuthUserCaches();
        AuditService::logRolePermissionToggled(
            $role->id,
            $permission->id,
            $granted,
            $role->name_ar ?: $role->name,
            $permission->slug
        );

        return response()->json([
            'ok' => true,
            'role_id' => $role->id,
            'permission_id' => $permission->id,
            'granted' => $granted,
        ]);
    }
}
