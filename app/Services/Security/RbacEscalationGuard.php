<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;

/**
 * Enforces: actors cannot assign roles or permissions stronger than their own (except superadmin).
 */
final class RbacEscalationGuard
{
    /** منحها يعادل امتلاك تعريفات RBAC — للمدير العام فقط */
    private const SUPERADMIN_ONLY_GRANT_SLUGS = [
        'settings.permissions.manage',
        'settings.roles.manage',
    ];

    public static function rolePriorityForSlug(?string $slug): int
    {
        if ($slug === null || $slug === '') {
            return (int) config('security.default_role_priority', 200);
        }
        $map = config('security.role_assignment_priority', []);

        return (int) ($map[strtolower($slug)] ?? config('security.default_role_priority', 200));
    }

    public static function actorMaxRolePriority(User $actor): int
    {
        if ($actor->isSuperAdmin()) {
            return PHP_INT_MAX;
        }

        $max = 0;
        if ($actor->role !== null && $actor->role !== '') {
            $max = max($max, self::rolePriorityForSlug((string) $actor->role));
        }
        foreach ($actor->roles()->pluck('slug') as $slug) {
            $max = max($max, self::rolePriorityForSlug((string) $slug));
        }

        return $max;
    }

    public static function assertCanAssignRole(User $actor, Role $targetRole): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $slug = strtolower((string) $targetRole->slug);
        if ($slug === 'superadmin') {
            throw new AuthorizationException('Only a superadmin may assign the superadmin role.');
        }

        $targetP = self::rolePriorityForSlug($slug);
        $actorP = self::actorMaxRolePriority($actor);
        if ($targetP > $actorP) {
            Log::warning('rbac_escalation_blocked', [
                'actor_id' => $actor->id,
                'target_role' => $slug,
                'actor_max_priority' => $actorP,
                'target_priority' => $targetP,
            ]);
            throw new AuthorizationException('You cannot assign a role higher than your own.');
        }
    }

    /**
     * @param  list<int>  $roleIds
     */
    public static function assertCanSyncRoles(User $actor, array $roleIds): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        foreach ($roleIds as $rid) {
            $role = Role::query()->find((int) $rid);
            if ($role) {
                self::assertCanAssignRole($actor, $role);
            }
        }
    }

    /**
     * @param  list<string>  $permissionSlugs  Direct legacy JSON grants (no leading !)
     */
    public static function assertCanGrantPermissionSlugs(User $actor, array $permissionSlugs): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        foreach ($permissionSlugs as $slug) {
            if (is_string($slug) && in_array($slug, self::SUPERADMIN_ONLY_GRANT_SLUGS, true)) {
                Log::warning('rbac_superadmin_only_grant_blocked', ['actor_id' => $actor->id, 'slug' => $slug]);
                throw new AuthorizationException('لا يمكن منح هذه الصلاحية إلا للمدير العام.');
            }
        }

        $allowed = array_fill_keys($actor->getPermissionSlugs(), true);
        foreach ($permissionSlugs as $slug) {
            if (! is_string($slug) || str_starts_with($slug, '!')) {
                continue;
            }
            if (! isset($allowed[$slug])) {
                Log::warning('rbac_permission_escalation_blocked', [
                    'actor_id' => $actor->id,
                    'denied_slug' => $slug,
                ]);
                throw new AuthorizationException('You cannot grant a permission you do not hold: '.$slug);
            }
        }
    }

    /**
     * @param  array<int, array{permission_id: int, granted?: bool}>  $overrides
     */
    public static function assertCanGrantOverrides(User $actor, array $overrides): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $allowed = array_fill_keys($actor->getPermissionSlugs(), true);
        foreach ($overrides as $o) {
            if (! ($o['granted'] ?? false)) {
                continue;
            }
            $perm = \App\Models\Permission::query()->find((int) ($o['permission_id'] ?? 0));
            if ($perm && in_array((string) $perm->slug, self::SUPERADMIN_ONLY_GRANT_SLUGS, true)) {
                Log::warning('rbac_superadmin_only_override_blocked', ['actor_id' => $actor->id, 'slug' => $perm->slug]);
                throw new AuthorizationException('لا يمكن منح هذه الصلاحية إلا للمدير العام.');
            }
            if ($perm && ! isset($allowed[(string) $perm->slug])) {
                Log::warning('rbac_override_escalation_blocked', [
                    'actor_id' => $actor->id,
                    'permission_id' => $perm->id,
                    'slug' => $perm->slug,
                ]);
                throw new AuthorizationException('You cannot grant a permission you do not hold.');
            }
        }
    }
}
