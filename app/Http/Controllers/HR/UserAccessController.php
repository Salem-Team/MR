<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Security\RbacEscalationGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserAccessController extends Controller
{
    /**
     * Get user's access data (roles, overrides, effective permissions).
     * Always returns JSON (used by UserAccessDialog via fetch).
     */
    public function edit(User $user)
    {
        $this->authorize('settings.roles.view');

        $user->load(['roles', 'roles.permissions' => fn ($q) => $q->inSubscription(), 'permissionOverrides' => fn ($q) => $q->whereIn('permission_id', Permission::inSubscription()->select('id'))]);

        $availableRoles = Role::with(['permissions' => fn ($q) => $q->inSubscription()])
            ->orderBy('name')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'name_ar' => $r->name_ar,
                'slug' => $r->slug,
                'permissions' => $r->permissions->pluck('slug')->toArray(),
            ]);

        $allPermissions = Permission::inSubscription()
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
                ]);
            });

        $inheritedPermissions = $user->roles
            ->flatMap(fn ($role) => $role->permissions)
            ->pluck('slug')
            ->unique()
            ->values()
            ->toArray();

        $assignedRoleIds = $user->roles->pluck('id')->toArray();
        if ($user->role) {
            $legacyRole = Role::where('slug', $user->role)->first();
            if ($legacyRole && ! in_array($legacyRole->id, $assignedRoleIds)) {
                $assignedRoleIds[] = $legacyRole->id;
                $legacyPermissions = $legacyRole->permissions->pluck('slug')->toArray();
                $inheritedPermissions = array_unique(array_merge($inheritedPermissions, $legacyPermissions));
            }
        }

        // Enterprise: per-user permission overrides (grant/revoke)
        $permissionOverrides = $user->permissionOverrides->map(fn ($o) => [
            'permission_id' => $o->permission_id,
            'granted' => $o->granted,
        ])->toArray();

        // Effective permissions (what the user actually has after roles + overrides)
        $effectivePermissions = $user->getPermissionSlugs();

        $directPermissions = is_array($user->permissions) ? array_filter($user->permissions, 'is_string') : [];

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status ?? 'active',
                'roles' => $assignedRoleIds,
                'direct_permissions' => $directPermissions,
                'permission_overrides' => $permissionOverrides,
            ],
            'inherited_permissions' => array_values($inheritedPermissions),
            'effective_permissions' => $effectivePermissions,
            'permission_overrides' => $permissionOverrides,
            'available_roles' => $availableRoles,
            'all_permissions' => $allPermissions,
        ]);
    }

    /**
     * Update user's access data (roles, permission overrides, status).
     * Prevents privilege escalation: current user cannot grant a permission they don't have.
     */
    public function update(Request $request, User $user)
    {
        $this->authorize('settings.roles.edit');

        $validated = $request->validateForm([
            'roles' => 'array',
            'roles.*' => 'exists:roles,id',
            'permissions' => 'array',
            'permissions.*' => 'string',
            'permission_overrides' => 'array',
            'permission_overrides.*.permission_id' => 'required|exists:permissions,id',
            'permission_overrides.*.granted' => 'boolean',
            'reset_permissions' => 'boolean',
            'status' => 'nullable|in:active,inactive',
        ]);

        $actor = auth()->user();
        if (isset($validated['roles'])) {
            RbacEscalationGuard::assertCanSyncRoles($actor, array_map('intval', $validated['roles']));
        }
        if (array_key_exists('permissions', $validated)) {
            $grantSlugs = array_values(array_filter(
                $validated['permissions'],
                fn ($p) => is_string($p) && $p !== '' && ! str_starts_with($p, '!')
            ));
            RbacEscalationGuard::assertCanGrantPermissionSlugs($actor, $grantSlugs);
        }
        if (isset($validated['permission_overrides'])) {
            RbacEscalationGuard::assertCanGrantOverrides($actor, $validated['permission_overrides']);
        }

        DB::beginTransaction();
        try {
            if (! empty($validated['reset_permissions'])) {
                $user->forceFill(['permissions' => []])->save();
                $user->permissionOverrides()->delete();
                $user->syncPermissionOverrides([]);
            }

            if (isset($validated['roles'])) {
                $user->syncRoles($validated['roles'], auth()->id());
                $primaryRole = 'employee';
                if (count($validated['roles']) > 0) {
                    $firstRole = Role::find($validated['roles'][0]);
                    if ($firstRole) {
                        $primaryRole = $firstRole->slug;
                    }
                }
                $user->forceFill(['role' => $primaryRole])->save();
            }

            if (array_key_exists('permissions', $validated)) {
                $user->forceFill(['permissions' => $validated['permissions']])->save();
            }

            if (isset($validated['permission_overrides'])) {
                $user->load('permissionOverrides');
                $oldOverrides = $user->permissionOverrides->map(fn ($o) => ['permission_id' => $o->permission_id, 'granted' => $o->granted])->toArray();
                $user->syncPermissionOverrides($validated['permission_overrides']);
                AuditService::logUserPermissionOverridesUpdated(
                    $user->id,
                    $user->name_ar ?: $user->name,
                    $oldOverrides,
                    $validated['permission_overrides']
                );
            }

            if (isset($validated['status'])) {
                $user->update(['status' => $validated['status']]);
            }

            $user->clearPermissionSlugsCache();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'تم تحديث صلاحيات المستخدم بنجاح',
                'user' => [
                    'id' => $user->id,
                    'roles' => $user->roles()->get(),
                    'permissions' => $user->permissions,
                    'effective_permissions' => $user->getPermissionSlugs(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء التحديث: '.$e->getMessage(),
            ], 500);
        }
    }
}
