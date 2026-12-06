<?php

namespace App\Support\Http;

/**
 * رسائل 404 آمنة للواجهة — لا تُعرَض أسماء نماذج Laravel أو معرفات داخلية للمستخدم.
 */
final class FriendlyNotFound
{
    public const PUBLIC_MESSAGE = 'الصفحة أو المورد غير موجود. قد يكون الرابط قديماً، أو السجل غير مدرج في هذه القائمة، أو تم حذفه.';

    public static function isTechnicalModelMessage(?string $message): bool
    {
        if ($message === null || $message === '') {
            return false;
        }

        return str_contains($message, 'No query results for model')
            || str_contains($message, 'Model could not be found');
    }

    /**
     * نص يُعرَض في UnifiedErrorPage / JSON 404.
     */
    public static function forPublic(?string $exceptionMessage): string
    {
        if ($exceptionMessage === null || $exceptionMessage === '') {
            return self::PUBLIC_MESSAGE;
        }
        if (self::isTechnicalModelMessage($exceptionMessage)) {
            return self::PUBLIC_MESSAGE;
        }
        if (strcasecmp(trim($exceptionMessage), 'Not Found') === 0) {
            return self::PUBLIC_MESSAGE;
        }
        // abort(404, 'رسالة قصيرة مخصصة') — طالما لا تُسرب مسارات النماذج
        if (strlen($exceptionMessage) < 160 && ! str_contains($exceptionMessage, 'App\\Models\\')) {
            return $exceptionMessage;
        }

        return self::PUBLIC_MESSAGE;
    }
}
