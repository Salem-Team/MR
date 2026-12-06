<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;

/**
 * Tenant resolution and helpers for SaaS multi-tenancy.
 */
class TenantService
{
    public function current(): ?Tenant
    {
        $tenant = request()->attributes->get('tenant');
        if ($tenant instanceof Tenant) {
            return $tenant;
        }
        $tenantId = request()->attributes->get('tenant_id');
        if ($tenantId) {
            return $this->findCached($tenantId);
        }
        if (auth()->check() && isset(auth()->user()->tenant_id)) {
            return $this->findCached(auth()->user()->tenant_id);
        }

        return null;
    }

    public function findCached(int $id): ?Tenant
    {
        $ttl = config('tenant.cache_ttl', 300);
        $key = 'tenant_'.$id;

        return Cache::remember($key, $ttl, fn () => Tenant::find($id));
    }

    public function findBySlug(string $slug): ?Tenant
    {
        return Tenant::where('slug', $slug)->where('status', 'active')->first();
    }

    public function clearCache(?int $tenantId = null): void
    {
        if ($tenantId) {
            Cache::forget('tenant_'.$tenantId);

            return;
        }
        Tenant::all()->each(fn (Tenant $t) => Cache::forget('tenant_'.$t->id));
    }
}
