<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * صفحات أخطاء HTML مستقلة (بدون Vite/Inertia) — نفس لغة التصميم: branding، RTL، Cairo.
 */
final class StandaloneErrorPage
{
    public static function variantForStatus(int $status): string
    {
        if ($status === 404) {
            return 'info';
        }
        if (in_array($status, [401, 403, 419, 503, 429], true)) {
            return 'warning';
        }
        if ($status >= 500) {
            return 'error';
        }

        return 'neutral';
    }

    /**
     * يختصر رسالة فشل اتصال قاعدة البيانات: يزيل استعلام SQL الطويل ويبقي SQLSTATE وConnection/Host/Port/Database.
     */
    public static function dbUnreachableDebugSummary(string $exceptionMessage): string
    {
        $s = $exceptionMessage;
        $s = preg_replace('/\s*,\s*SQL:\s*.+$/s', '', $s) ?? $s;
        $s = preg_replace('/\s+SQL:\s*.+$/s', '', $s) ?? $s;

        return Str::limit(trim($s), 360);
    }

    /**
     * @param  string  $messageHtml  HTML آمن مُعدّ من الخادم فقط (e() للنصوص القادمة من المستخدم)
     */
    public static function make(
        int $status,
        string $pageTitle,
        string $heading,
        string $messageHtml,
        ?string $variant = null,
        ?string $debugHtml = null,
        bool $actions = true,
    ): Response {
        $variant ??= self::variantForStatus($status);

        return response()->view('errors.standalone', [
            'pageTitle' => $pageTitle,
            'heading' => $heading,
            'messageHtml' => $messageHtml,
            'statusCode' => $status,
            'variant' => $variant,
            'debugHtml' => $debugHtml,
            'actions' => $actions, // false when the home and login links lead back to this same page
        ], $status);
    }

    /**
     * @param  list<string>  $paragraphsPlain  فقرات نصية تُهرب تلقائياً
     */
    public static function fromParagraphs(
        int $status,
        string $pageTitle,
        string $heading,
        array $paragraphsPlain,
        ?string $variant = null,
        ?string $debugHtml = null,
        bool $actions = true,
    ): Response {
        $messageHtml = collect($paragraphsPlain)
            ->map(static fn (string $p): string => '<p class="crm-err__p">'.e($p).'</p>')
            ->implode('');

        return self::make($status, $pageTitle, $heading, $messageHtml, $variant, $debugHtml, $actions);
    }
}
