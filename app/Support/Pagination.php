<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

class Pagination
{
    /**
     * per_page آمن وموحّد لكل القوائم.
     *
     * القصّ الساذج max(1, min((int) $raw, $max)) كان يحوّل القيم غير الصالحة إلى «صف واحد لكل صفحة»:
     * - «الكل» من فوتر Vuetify يرسل -1 → كانت تتحول إلى 1 بدلاً من أكبر صفحة مسموحة.
     * - أي قيمة غير رقمية تصبح 0 بعد (int) → كانت تتحول إلى 1 بدلاً من الافتراضي.
     */
    public static function perPage(Request $request, int $default = 15): int
    {
        $max = (int) config('performance.max_per_page', 100);
        $raw = $request->input('per_page');

        if ($raw === null || ! is_numeric($raw)) {
            return min($default, $max);
        }

        $value = (int) $raw;
        if ($value <= 0) {
            return $max;
        }

        return min($value, $max);
    }
}
