<?php

declare(strict_types=1);

namespace App\Support\Queue;

use App\Models\User;

/**
 * تصدير عبر الطابور (خصوصاً مع queue=sync) لا يجب أن يستخدم Auth::login/logout لأن ذلك يُعيد توليد الجلسة ويمسح تسجيل دخول المستخدم الحقيقي.
 * بدلاً من ذلك نضبط tenant_id على الطلب الحالي ليتعرّف عليه BelongsToTenant و ReportService طوال تنفيذ الـ Job.
 */
final class ExportTenantContext
{
    /**
     * @template T
     *
     * @param  callable(?User): T  $callback
     * @return T
     */
    public static function run(int $userId, callable $callback): mixed
    {
        $user = User::find($userId);

        $previousTenantAttr = request()->attributes->get('tenant_id');
        $tenantOverridden = false;
        if ($user !== null && isset($user->tenant_id) && (int) $user->tenant_id > 0) {
            request()->attributes->set('tenant_id', (int) $user->tenant_id);
            $tenantOverridden = true;
        }

        try {
            return $callback($user);
        } finally {
            if ($tenantOverridden) {
                if ($previousTenantAttr !== null && $previousTenantAttr !== '') {
                    request()->attributes->set('tenant_id', $previousTenantAttr);
                } else {
                    request()->attributes->remove('tenant_id');
                }
            }
        }
    }
}
