<?php

declare(strict_types=1);

namespace App\Support\Queue;

/**
 * توجيه اختياري لوظائف التصدير الثقيلة إلى اتصال queue آخر (مثل background) بعد الرد.
 * لا نفعّل background تلقائياً مع sync — على بعض الأنظمة (Windows / proc_open) قد يفشل التشغيل أو يمنع إكمال الطلب.
 * التفعيل الصريح: EXPORT_HEAVY_QUEUE_CONNECTION=background في .env
 */
final class ExportHeavyJobConnection
{
    /**
     * اسم اتصال queue للتصدير بعد الرد، أو null لاستخدام السلوك الافتراضي (نفس اتصال الطابور الافتراضي).
     */
    public static function forDispatchAfterResponse(): ?string
    {
        $raw = config('export.heavy_job_connection');

        if ($raw === false || $raw === '0' || $raw === 0 || $raw === null) {
            return null;
        }

        if (is_string($raw) && $raw !== '') {
            $lower = strtolower(trim($raw));

            if (in_array($lower, ['0', 'false', 'off', 'no', 'default'], true)) {
                return null;
            }

            return $raw;
        }

        return null;
    }
}
