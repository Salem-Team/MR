<?php

namespace App\Support\Pdf;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * توليد PDF بمحرك Chromium headless بدلاً من DomPDF.
 *
 * السبب: DomPDF لا يدعم flexbox/grid/التدرجات ولا يطبّق خوارزمية BiDi العربية،
 * فتخرج المستندات بجودة بصرية رديئة رغم أن قوالب الطباعة HTML ممتازة في المتصفح.
 * هذا المحرك يولّد الـ PDF من نفس قالب الطباعة فيتطابق الناتج مع ما يراه المستخدم.
 *
 * يستدعي chrome مباشرة (‎--headless --print-to-pdf‎) بلا أي طبقات وسيطة.
 * عند أي فشل (Chromium غير متاح، مهلة، خطأ) يُعيد null ليتكفّل المستدعي
 * بالتراجع إلى DomPDF — لا يكسر التصدير أبداً.
 */
final class ChromiumPdfRenderer
{
    /** مفتاح كاش لتعطيل المحاولات مؤقتاً بعد فشل (يمنع إبطاء كل طلب تصدير عند تعطل المحرك) */
    private const UNAVAILABLE_CACHE_KEY = 'chromium_pdf_unavailable';

    private const UNAVAILABLE_TTL_SECONDS = 600;

    public static function isEnabled(): bool
    {
        return (bool) config('export.chromium_pdf_enabled', true)
            && ! Cache::has(self::UNAVAILABLE_CACHE_KEY)
            && self::resolveBinary() !== null;
    }

    /**
     * مسار chrome/chromium: من الإعدادات أولاً ثم المسارات الشائعة.
     */
    public static function resolveBinary(): ?string
    {
        $configured = trim((string) config('export.chromium_binary', ''));
        if ($configured !== '') {
            return is_file($configured) ? $configured : null;
        }

        $candidates = [
            // chrome-headless-shell مفضّل: مبني للطباعة فقط، بلا خدمات خلفية تعلّق الإقلاع
            '/opt/chromium-pdf-hs/chrome-headless-shell',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/google-chrome',
            '/usr/bin/chromium-browser',
            '/usr/bin/chromium',
            'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * يولّد PDF من Blade view ويعيد المحتوى الثنائي، أو null للتراجع إلى DomPDF.
     *
     * @param  array{landscape?: bool}  $options
     */
    public static function renderViewToPdf(string $view, array $data, array $options = []): ?string
    {
        if (! self::isEnabled()) {
            return null;
        }

        try {
            $html = View::make($view, $data)->render();
        } catch (\Throwable $e) {
            Log::warning('ChromiumPdfRenderer: view render failed', ['view' => $view, 'error' => $e->getMessage()]);

            return null;
        }

        return self::renderHtmlToPdf($html, $options);
    }

    /**
     * @param  array{landscape?: bool}  $options
     */
    public static function renderHtmlToPdf(string $html, array $options = []): ?string
    {
        $binary = self::resolveBinary();
        if (! self::isEnabled() || $binary === null) {
            return null;
        }

        $tmpDir = storage_path('app/chromium-pdf');
        // بيئة معزولة مملوكة لمستخدم PHP — مجلدات مشتركة في ‎/tmp‎ قد يكون أنشأها
        // مستخدم آخر (root مثلاً) فيعجز crashpad عن الكتابة وينهار chrome بـ SIGTRAP
        $runtimeDir = $tmpDir.DIRECTORY_SEPARATOR.'runtime';
        File::ensureDirectoryExists($runtimeDir);

        $id = (string) Str::uuid();
        $htmlPath = $tmpDir.DIRECTORY_SEPARATOR.$id.'.html';
        $pdfPath = $tmpDir.DIRECTORY_SEPARATOR.$id.'.pdf';
        $profileDir = $runtimeDir.DIRECTORY_SEPARATOR.'profile-'.$id;

        try {
            File::put($htmlPath, self::injectPageCss($html, ! empty($options['landscape'])));

            $process = new Process(
                [
                    $binary,
                    '--headless',
                    // sandbox غير متاح تحت php-fpm/queue users؛ المحتوى HTML محلي نولّده نحن
                    '--no-sandbox',
                    '--disable-gpu',
                    '--disable-dev-shm-usage',
                    '--disable-crash-reporter',
                    // chrome الكامل يجري اتصالات GCM/component-update عند الإقلاع وتعلّق الطباعة
                    // عند اضطراب الشبكة — نعطلها (chrome-headless-shell الموصى به لا يحتاجها أصلاً)
                    '--disable-background-networking',
                    '--disable-component-update',
                    '--disable-sync',
                    '--crash-dumps-dir='.$runtimeDir,
                    // بروفايل فريد لكل عملية: يمنع تعارض SingletonLock بين تصديرات متزامنة
                    '--user-data-dir='.$profileDir,
                    '--no-pdf-header-footer',
                    // ينتظر تحميل الخطوط المضمّنة: بدونها تُطبع قرابة ربع النسخ وكلامها ناقص
                    '--virtual-time-budget=10000',
                    '--print-to-pdf='.$pdfPath,
                    self::fileUrl($htmlPath),
                ],
                base_path(),
                [
                    'HOME' => $runtimeDir,
                    'XDG_CONFIG_HOME' => $runtimeDir,
                    'XDG_CACHE_HOME' => $runtimeDir,
                    'TMPDIR' => $runtimeDir,
                ],
                null,
                (float) config('export.chromium_timeout', 60),
            );
            // مهلة Chrome نفسها 60ث: بدون هذا يقتل حد تنفيذ PHP الطلب (500) قبل انتهاء التوليد
            set_time_limit((int) config('export.chromium_timeout', 60) + 60);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($pdfPath)) {
                self::markUnavailable($process->getErrorOutput() ?: $process->getOutput());

                return null;
            }

            $bytes = (string) File::get($pdfPath);

            return $bytes !== '' ? $bytes : null;
        } catch (\Throwable $e) {
            self::markUnavailable($e->getMessage());

            return null;
        } finally {
            @unlink($htmlPath);
            @unlink($pdfPath);
            File::deleteDirectory($profileDir);
        }
    }

    /**
     * يضبط مقاس الورقة والهوامش عبر ‎@page‎ (لا توجد أعلام margins في ‎--print-to-pdf‎).
     */
    private static function injectPageCss(string $html, bool $landscape): string
    {
        $css = sprintf(
            '<style>@page { size: A4 %s; margin: 10mm 8mm 12mm; }</style>',
            $landscape ? 'landscape' : 'portrait',
        );

        $headClose = stripos($html, '</head>');
        if ($headClose !== false) {
            return substr_replace($html, $css, $headClose, 0);
        }

        return $css.$html;
    }

    private static function fileUrl(string $absolutePath): string
    {
        $path = str_replace('\\', '/', $absolutePath);

        return preg_match('/^[A-Za-z]:\//', $path) ? 'file:///'.$path : 'file://'.$path;
    }

    private static function markUnavailable(string $reason): void
    {
        Cache::put(self::UNAVAILABLE_CACHE_KEY, true, self::UNAVAILABLE_TTL_SECONDS);
        Log::warning('ChromiumPdfRenderer: rendering failed, falling back to DomPDF for '.(self::UNAVAILABLE_TTL_SECONDS / 60).' minutes', [
            'reason' => Str::limit(trim($reason), 800),
        ]);
    }
}
