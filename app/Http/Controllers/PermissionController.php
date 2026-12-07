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
class PermissionController extends Controller
{
    use AuthorizesRbacDefinitionChanges;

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
