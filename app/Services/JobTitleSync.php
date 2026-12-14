<?php

namespace App\Services;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Support\HrTenantScopedCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Keeps job titles (designations) and non-excluded roles linked 1:1. */
final class JobTitleSync
{
    /** Compared without "_", "-" and spaces. These slugs carry built-in powers (see User::hasFullUiAccess). */
    private const RESERVED = ['superadmin', 'admin', 'client', 'employee', 'branchmanager', 'owner', 'superuser', 'root'];

    /** False while older migrations run before role_id exists. */
    public static function ready(): bool
    {
        return Schema::hasColumn('designations', 'role_id');
    }

    public static function isJobRole(?Role $role): bool
    {
        return $role !== null && ! $role->is_system && ! self::isReserved((string) $role->slug);
    }

    private static function isReserved(string $slug): bool
    {
        return in_array(strtolower(preg_replace('/[\s_\-]+/', '', $slug)), self::RESERVED, true);
    }

    /** All tenants: roles are global, and a submitted id is not necessarily in the current tenant. */
    public static function designations(): Builder
    {
        return Designation::withoutGlobalScope('tenant');
    }

    public static function roleFor(mixed $designationId): ?Role
    {
        if (! $designationId || ! self::ready()) {
            return null;
        }
        $role = self::designations()->find((int) $designationId)?->role;

        return self::isJobRole($role) ? $role : null;
    }

    public static function linkDesignation(Designation $designation): void
    {
        $role = self::matchByName(
            Role::query()->whereNotIn('id', self::designations()->whereNotNull('role_id')->select('role_id')),
            $designation,
            fn (Role $r) => self::isJobRole($r)
        );

        if (! $role) {
            $base = Str::slug($designation->name, '_') ?: 'job';
            $slug = $base;
            for ($i = 2; self::isReserved($slug) || Role::withTrashed()->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'_'.$i;
            }
            $role = new Role([
                'name' => $designation->name,
                'name_ar' => $designation->name_ar,
                'slug' => $slug,
                'is_system' => false,
                'is_active' => true,
            ]);
            $role->saveQuietly();
            $employee = Role::where('slug', 'employee')->first();
            if ($employee) {
                $role->assignPermissions($employee->permissions()->pluck('permissions.id')->all());
            }
        }

        $designation->forceFill(['role_id' => $role->id])->saveQuietly();
        $designation->setRelation('role', $role);
    }

    public static function linkRole(Role $role): void
    {
        $designation = self::matchByName(self::designations()->whereNull('role_id'), $role)
            ?? new Designation(['name' => $role->name, 'name_ar' => $role->name_ar, 'level' => 'junior', 'is_active' => true]);
        $designation->forceFill(['role_id' => $role->id])->saveQuietly();
        self::forgetList($designation);
    }

    private static function matchByName(Builder $query, Designation|Role $source, ?callable $accept = null): Designation|Role|null
    {
        $candidates = $query->orderBy('id')->get()->filter($accept ?? fn () => true);
        $same = fn (?string $a, ?string $b) => $a !== null && $a !== '' && Str::lower(trim($a)) === Str::lower(trim((string) $b));

        return $candidates->first(fn ($c) => $same($c->name, $source->name))
            ?? $candidates->first(fn ($c) => $same($c->name_ar, $source->name_ar));
    }

    public static function forgetList(Designation $designation): void
    {
        HrTenantScopedCache::forgetDesignationsList((int) $designation->tenant_id);
    }

    /** The user's job title changed: swap job roles to match it. Excluded roles are never touched. */
    public static function applyDesignation(User $user, mixed $previousId): void
    {
        if (! self::ready()) {
            return;
        }
        $new = self::roleFor($user->designation_id);
        $held = $user->roles()->get()->filter(fn (Role $r) => self::isJobRole($r));
        // Clearing the title drops only the old title's role; choosing one replaces every other job role.
        $drop = $user->designation_id
            ? $held->reject(fn (Role $r) => $r->id === $new?->id)
            : $held->where('id', self::roleFor($previousId)?->id);
        $add = $new && ! $held->contains('id', $new->id);

        // Lead distribution and the workflow screens read users.role, not the pivot.
        $primary = $new && in_array($new->slug, User::WORKFLOW_ROLES, true) && in_array($user->role, [null, '', 'employee'], true);
        if ($primary) {
            $user->forceFill(['role' => $new->slug])->saveQuietly();
        }

        if ($drop->isEmpty() && ! $add) {
            return;
        }
        if ($drop->isNotEmpty()) {
            $user->roles()->detach($drop->pluck('id')->all());
        }
        if ($add) {
            $user->roles()->attach($new->id, ['assigned_at' => now(), 'assigned_by' => auth()->id()]);
        }
        // The legacy column also grants by slug, so it must not keep a removed job role.
        if ($drop->contains('slug', $user->role)) {
            $user->forceFill(['role' => $new?->slug ?? 'employee'])->saveQuietly();
        }
        $user->clearPermissionSlugsCache();
        HandleInertiaRequests::forgetAuthUserCache($user->id);
    }

    /**
     * The user's roles changed: move designation_id to match, without touching other roles.
     *
     * @param  array<int>  $attached
     * @param  array<int>  $detached
     */
    public static function followRoles(User $user, array $attached, array $detached): void
    {
        if (($attached === [] && $detached === []) || ! self::ready()) {
            return;
        }
        $titleFor = fn (array $roleIds) => self::designations()->whereIn('role_id', $roleIds)->get()
            ->first(fn (Designation $d) => self::isJobRole($d->role));

        $title = $titleFor($attached);
        if (! $title) {
            $current = $user->designation_id ? self::designations()->find($user->designation_id) : null;
            if (! $current || ! in_array($current->role_id, $detached)) {
                return;
            }
            $title = $titleFor($user->roles()->pluck('roles.id')->all());
        }

        self::setDesignation($user, $title?->id);
    }

    public static function setDesignation(User $user, ?int $designationId): void
    {
        $previous = $user->designation_id;
        if ((int) $previous === (int) $designationId) {
            return;
        }
        $user->forceFill(['designation_id' => $designationId])->saveQuietly();
        foreach (array_filter([$previous, $designationId]) as $id) {
            self::designations()->find($id)?->updateEmployeeCount();
        }
    }
}
