<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * Shared-DB multi-tenancy: scope all queries to current tenant.
 * Use on every model that has tenant_id.
 */
trait BelongsToTenant
{
    /** @var int|null Resolved default tenant for rows created without auth context */
    protected static ?int $cachedDefaultTenantIdForCreating = null;

    protected static bool $defaultTenantIdForCreatingResolved = false;

    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $tenantId = static::currentTenantId();
            if ($tenantId !== null) {
                $query->where((new static)->getTable().'.tenant_id', $tenantId);
            }
        });

        static::creating(function (Model $model) {
            $table = $model->getTable();
            if (! Schema::hasColumn($table, 'tenant_id')) {
                return;
            }
            if (! empty($model->tenant_id)) {
                return;
            }
            $tenantId = static::currentTenantId() ?? static::resolveDefaultTenantIdForCreating();
            if ($tenantId !== null) {
                $model->tenant_id = $tenantId;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Run a query without tenant scope (use with extreme care; superadmin/console only).
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('tenant');
    }

    protected static function currentTenantId(): ?int
    {
        $tid = request()->attributes->get('tenant_id');
        if ($tid !== null && $tid !== '') {
            return (int) $tid;
        }
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }
        $user = auth()->user();
        if ($user && isset($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        return null;
    }

    /**
     * When no authenticated tenant (jobs, tests, queue): attach rows to default tenant so route model binding + scopes stay consistent.
     */
    protected static function resolveDefaultTenantIdForCreating(): ?int
    {
        if (static::$defaultTenantIdForCreatingResolved) {
            return static::$cachedDefaultTenantIdForCreating;
        }
        static::$defaultTenantIdForCreatingResolved = true;
        try {
            if (! Schema::hasTable('tenants')) {
                return static::$cachedDefaultTenantIdForCreating = null;
            }
            $slug = (string) config('tenant.default_slug', 'default');
            $id = Tenant::query()->where('slug', $slug)->value('id')
                ?? Tenant::query()->orderBy('id')->value('id');
            static::$cachedDefaultTenantIdForCreating = $id !== null ? (int) $id : null;

            return static::$cachedDefaultTenantIdForCreating;
        } catch (\Throwable) {
            static::$cachedDefaultTenantIdForCreating = null;

            return null;
        }
    }
}
