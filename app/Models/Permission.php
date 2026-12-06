<?php

namespace App\Models;

use App\Services\PermissionRegistryService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Permission extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'name_ar',
        'slug',
        'module',
        'description',
        'description_ar',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Permission $permission): void {
            if ($permission->is_active && $permission->deleted_at === null) {
                PermissionRegistryService::ensureSuperAdminHasPermission($permission);
            }
        });

        static::restored(function (Permission $permission): void {
            if ($permission->is_active) {
                PermissionRegistryService::ensureSuperAdminHasPermission($permission);
            }
        });

        static::updated(function (Permission $permission): void {
            if ($permission->wasChanged(['is_active', 'deleted_at'])) {
                PermissionRegistryService::grantSuperAdminAllActivePermissions();
            }
        });

        static::deleted(function (): void {
            PermissionRegistryService::grantSuperAdminAllActivePermissions();
        });
    }

    /**
     * Get roles that have this permission
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permission')
            ->withTimestamps();
    }

    /**
     * Scope: Filter active permissions
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Filter by module
     */
    public function scopeForModule($query, string $module)
    {
        return $query->where('module', $module);
    }
}
