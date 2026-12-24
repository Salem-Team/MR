<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Role extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'name_ar',
        'slug',
        'description',
        'description_ar',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get permissions for this role
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission')
            ->withTimestamps();
    }

    /**
     * Get users with this role
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_role')
            ->withPivot('assigned_at', 'assigned_by')
            ->withTimestamps();
    }

    public function designation(): HasOne
    {
        return $this->hasOne(Designation::class)->withoutGlobalScope('tenant');
    }

    /**
     * Check if role has a specific permission
     */
    public function hasPermission(string $permissionSlug): bool
    {
        return $this->permissions()->where('slug', $permissionSlug)->exists();
    }

    /**
     * Assign permissions to role (replaces pivot).
     * Uses chunked attach so large sets (1000+) stay under SQLite / driver limits on IN() and bulk inserts.
     */
    public function assignPermissions(array $permissionIds): void
    {
        $permissionIds = [...$permissionIds, ...$this->permissions()->outsideSubscription()->pluck('permissions.id')];
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $permissionIds),
            static fn (int $id) => $id > 0
        )));
        sort($ids);

        DB::transaction(function () use ($ids) {
            $this->permissions()->detach();
            if ($ids === []) {
                return;
            }
            foreach (array_chunk($ids, 400) as $chunk) {
                $this->permissions()->attach($chunk);
            }
        });

        $this->clearUsersPermissionCache();
    }

    /**
     * Clear permission cache for all users that have this role (enterprise: keep UI/API in sync).
     */
    public function clearUsersPermissionCache(): void
    {
        \App\Services\RbacCacheService::bumpVersion();
    }

    /**
     * Remove permissions from role
     */
    public function removePermissions(array $permissionIds): void
    {
        $this->permissions()->detach($permissionIds);
    }

    /**
     * Scope: Filter active roles
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Filter non-system roles
     */
    public function scopeNonSystem($query)
    {
        return $query->where('is_system', false);
    }
}
