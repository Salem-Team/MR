<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * قوائم HR (أقسام / مسميات) مُخزّنة مع نطاق المستأجر حتى لا تختلط بيانات tenants في الإنتاج.
 */
final class HrTenantScopedCache
{
    public static function tenantIdFromRequest(?Request $request = null): ?int
    {
        $request ??= request();
        $tid = $request->attributes->get('tenant_id');
        if ($tid !== null && $tid !== '') {
            return (int) $tid;
        }
        $u = $request->user();
        if ($u && isset($u->tenant_id)) {
            return (int) $u->tenant_id;
        }

        return null;
    }

    public static function departmentsListKey(?int $tenantId): string
    {
        return 'hr_departments_list_t'.($tenantId ?? 0);
    }

    public static function designationsListKey(?int $tenantId): string
    {
        return 'hr_designations_list_t'.($tenantId ?? 0);
    }

    public static function forgetDepartmentsList(?int $tenantId): void
    {
        Cache::forget(self::departmentsListKey($tenantId));
        Cache::forget('hr_departments_list');
    }

    public static function forgetDesignationsList(?int $tenantId): void
    {
        Cache::forget(self::designationsListKey($tenantId));
        Cache::forget('hr_designations_list');
    }
}
