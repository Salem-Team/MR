<?php

namespace App\Support\Pdf;

use App\Support\Platform\Tenancy;
use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PdfExportHelper
{
    /**
     * Passthrough (kept for @arabic directive BC). التشكيل أصبح مركزياً في
     * {@see shapeHtmlForDompdf()} على HTML النهائي — أي تشكيل إضافي هنا يسبب انعكاساً مزدوجاً.
     */
    public static function reshapeText(?string $text): string
    {
        return $text ?? '';
    }

    /**
     * تشكيل عربي لـ DomPDF دائماً (بدون الاعتماد على EXPORT_PDF_ARABIC_GLYPH_RESHAPE).
     * DomPDF لا يطبّق RTL/ربط الحروف كالمتصفح؛ utf8Glyphs يضع الحروف بترتيب الرسم الصحيح.
     */
    public static function dompdfArabic(?string $text): string
    {
        if ($text === null) {
            return '';
        }
        $text = (string) $text;
        if ($text === '' || is_numeric($text)) {
            return $text;
        }
        if (! preg_match('/\p{Arabic}/u', $text)) {
            return $text;
        }

        static $arabic = null;
        $arabic ??= new Arabic;

        return $arabic->utf8Glyphs($text, 1000, true, true);
    }

    /**
     * Reshape complex array data (headers, rows, nested arrays)
     */
    public static function reshapeData($data)
    {
        if (is_array($data)) {
            return array_map([self::class, 'reshapeData'], $data);
        }

        if (is_string($data)) {
            return self::reshapeText($data);
        }

        return $data;
    }

    /**
     * Reshape table headers and rows (logical column order preserved; use RTL in HTML/CSS).
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public static function reshapeTable(array $headers, array $rows): array
    {
        $reshapedHeaders = array_map([self::class, 'reshapeText'], $headers);
        $reshapedRows = array_map(function ($row) {
            return array_map([self::class, 'reshapeText'], $row);
        }, $rows);

        return [
            'headers' => $reshapedHeaders,
            'rows' => $reshapedRows,
        ];
    }

    /**
     * Logo as data URI for DomPDF (avoids broken file:// paths on Windows).
     */
    public static function logoDataUri(?string $logoPublicPath = null): ?string
    {
        $rel = $logoPublicPath ?? '';
        if ($rel === '' && function_exists('branding')) {
            try {
                $payload = branding()->get();
                foreach (['logoLightUrl', 'logoDarkUrl', 'logoUrl'] as $key) {
                    $url = $payload[$key] ?? '';
                    if (! is_string($url) || $url === '') {
                        continue;
                    }
                    if (str_starts_with($url, 'data:')) {
                        return $url;
                    }
                    if (! str_starts_with($url, 'http')) {
                        $path = parse_url($url, PHP_URL_PATH);
                        $rel = ltrim(is_string($path) && $path !== '' ? $path : $url, '/');
                        break;
                    }
                }
            } catch (\Throwable) {
            }
        }
        if ($rel === '') {
            $rel = trim((string) config('export.logo_public_path', ''));
        }
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        $candidates = array_values(array_filter([
            $rel !== '' ? public_path($rel) : null,
            // the files below belong to the original company
            ...(Tenancy::current() ? [] : [
                public_path('branding/logo-light.png'),
                public_path('branding/logo-light.svg'),
                public_path('branding/logo-dark.png'),
                public_path('branding/logo-dark.svg'),
                public_path('branding/favicon.png'),
                public_path('branding/default-logo.svg'),
                public_path('logo.svg'),
                resource_path('assets/images/logo.svg'),
            ]),
        ]));

        foreach ($candidates as $path) {
            if ($path && File::exists($path) && File::isFile($path)) {
                $mime = File::mimeType($path) ?: 'image/png';

                return 'data:'.$mime.';base64,'.base64_encode(File::get($path));
            }
        }

        // Remote ROOTK logo URL — best-effort fetch for PDF embeds
        if (function_exists('branding')) {
            try {
                foreach ([branding()->logoLightUrl(), branding()->logoDarkUrl()] as $url) {
                    if (! is_string($url) || ! str_starts_with($url, 'http')) {
                        continue;
                    }
                    $bin = @file_get_contents($url);
                    if (! is_string($bin) || $bin === '') {
                        continue;
                    }
                    $mime = 'image/png';
                    if (str_contains($url, '.svg')) {
                        $mime = 'image/svg+xml';
                    } elseif (str_contains($url, '.jpg') || str_contains($url, '.jpeg')) {
                        $mime = 'image/jpeg';
                    } elseif (str_contains($url, '.webp')) {
                        $mime = 'image/webp';
                    }

                    return 'data:'.$mime.';base64,'.base64_encode($bin);
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /**
     * Public URL for the office logo (browser print / HTML), same resolution as {@see logoDataUri()}.
     */
    public static function publicLogoAssetUrl(): ?string
    {
        if (function_exists('branding')) {
            try {
                $url = branding()->logoLightUrl();
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            } catch (\Throwable) {
            }
        }

        $rel = trim((string) config('export.logo_public_path', ''));
        if ($rel !== '' && File::exists(public_path($rel))) {
            return asset($rel);
        }

        foreach (['branding/logo-light.png', 'branding/logo-light.svg', 'branding/default-logo.svg'] as $candidate) {
            if (File::exists(public_path($candidate))) {
                return asset($candidate);
            }
        }

        return null;
    }

    /**
     * Absolute file URL for @font-face src in DomPDF (Windows-safe).
     */
    public static function dompdfFileUrl(string $absolutePath): string
    {
        $resolved = realpath($absolutePath) ?: $absolutePath;
        $path = str_replace('\\', '/', $resolved);
        if (preg_match('/^[A-Za-z]:\//', $path)) {
            return 'file:///'.$path;
        }

        return 'file://'.$path;
    }

    /**
     * Resolve Amiri TTF paths (public/fonts first, then DomPDF cache under storage/fonts).
     *
     * @return array{regular: ?string, bold: ?string}
     */
    public static function resolvedAmiriFontPaths(): array
    {
        $regular = null;
        foreach ([public_path('fonts/Amiri-Regular.ttf'), public_path('fonts/amiri-regular.ttf')] as $p) {
            if (is_file($p)) {
                $regular = $p;
                break;
            }
        }
        if ($regular === null) {
            $g = glob(storage_path('fonts/amiri_normal_*.ttf')) ?: [];
            $regular = $g[0] ?? null;
        }

        $bold = null;
        foreach ([public_path('fonts/Amiri-Bold.ttf')] as $p) {
            if (is_file($p)) {
                $bold = $p;
                break;
            }
        }
        if ($bold === null) {
            $g = glob(storage_path('fonts/amiri_bold_*.ttf')) ?: [];
            $bold = $g[0] ?? null;
        }

        return [
            'regular' => $regular,
            'bold' => $bold ?? $regular,
        ];
    }

    /**
     * @font-face rules for PDF HTML views (empty if no Amiri files found).
     */
    public static function fontFaceCssForDompdf(): string
    {
        $f = self::resolvedAmiriFontPaths();
        if ($f['regular'] === null) {
            return '';
        }

        $urlR = self::dompdfFileUrl($f['regular']);
        $urlB = self::dompdfFileUrl((string) $f['bold']);

        return <<<CSS
@font-face {
    font-family: 'Amiri';
    font-style: normal;
    font-weight: normal;
    src: url("{$urlR}") format('truetype');
}
@font-face {
    font-family: 'Amiri';
    font-style: normal;
    font-weight: bold;
    src: url("{$urlB}") format('truetype');
}

CSS;
    }

    /**
     * @font-face بخط Amiri مدمجاً كـ data URI — لقوالب Chromium.
     *
     * Chromium يرفض تحميل الخطوط عبر file:// من صفحة file:// (قيود CORS)، وسيرفرات
     * الإنتاج لا تحتوي خطاً عربياً بجودة الطباعة (DejaVu فقط)، فندمج الخط في CSS.
     */
    public static function fontFaceCssDataUri(): string
    {
        static $css = null;
        if ($css !== null) {
            return $css;
        }

        $f = self::resolvedAmiriFontPaths();
        if ($f['regular'] === null) {
            return $css = '';
        }

        $encode = static function (?string $path): ?string {
            if ($path === null || ! is_file($path)) {
                return null;
            }
            $bytes = @file_get_contents($path);

            return $bytes === false ? null : base64_encode($bytes);
        };

        $regular = $encode($f['regular']);
        if ($regular === null) {
            return $css = '';
        }
        $bold = $encode($f['bold']) ?? $regular;

        return $css = <<<CSS
@font-face {
    font-family: 'AmiriPdf';
    font-style: normal;
    font-weight: 400;
    src: url(data:font/truetype;charset=utf-8;base64,{$regular}) format('truetype');
}
@font-face {
    font-family: 'AmiriPdf';
    font-style: normal;
    font-weight: 700;
    src: url(data:font/truetype;charset=utf-8;base64,{$bold}) format('truetype');
}

CSS;
    }

    /** خط Cairo (خط النظام) مضمّن لملفات Chromium؛ DomPDF لا يقرأ woff2 فيظل على Amiri. */
    public static function fontFaceCssCairo(): string
    {
        $css = '';
        foreach (['CairoPdf' => 'arabic', 'CairoPdfLatin' => 'latin'] as $family => $subset) {
            foreach ([400, 700] as $weight) {
                $data = base64_encode((string) file_get_contents(resource_path("fonts/cairo/cairo-{$subset}-{$weight}-normal.woff2")));
                $css .= "@font-face { font-family: '{$family}'; font-weight: {$weight}; src: url(data:font/woff2;base64,{$data}) format('woff2'); }\n";
            }
        }

        return $css;
    }

    /**
     * يفكّك نصاً قانونياً حراً (وصف/شروط) إلى كتل قابلة للتنسيق: عنوان بند، نقطة،
     * بند مرقّم، فاصل، أو فقرة. الهدف أن يخرج PDF منظماً حتى لو لصق المستخدم نصاً خاماً.
     *
     * @return list<array{type: string, text: string, marker?: string}>
     */
    public static function legalTextBlocks(?string $text): array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        $lines = preg_split('/\n/u', str_replace(["\r\n", "\r"], "\n", $text)) ?: [];
        $blocks = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^[-–—_=*·.]{3,}$/u', $line)) {
                $blocks[] = ['type' => 'divider', 'text' => ''];

                continue;
            }

            if (preg_match('/^([•◦●○o*+\-–—])\s+(.+)$/u', $line, $m)) {
                $blocks[] = ['type' => 'bullet', 'text' => trim($m[2])];

                continue;
            }

            if (preg_match('/^([0-9\x{0660}-\x{0669}]{1,3})\s*[.)\-–]\s+(.+)$/u', $line, $m)) {
                $blocks[] = ['type' => 'numbered', 'marker' => $m[1], 'text' => trim($m[2])];

                continue;
            }

            $blocks[] = [
                'type' => self::looksLikeLegalHeading($line) ? 'heading' : 'paragraph',
                'text' => $line,
            ];
        }

        return $blocks;
    }

    /**
     * عنوان بند: سطر قصير يبدأ بترتيب عربي/كلمة بنيوية، أو ينتهي بنقطتين.
     */
    private static function looksLikeLegalHeading(string $line): bool
    {
        if (mb_strlen($line) > 90) {
            return false;
        }

        $normalized = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}]/u', '', $line) ?? $line;
        $normalized = ltrim($normalized, "«\"'([{ \t");

        $prefixes = [
            'اولا', 'أولا', 'ثانيا', 'ثالثا', 'رابعا', 'خامسا', 'سادسا', 'سابعا', 'ثامنا', 'تاسعا', 'عاشرا',
            'البند', 'المادة', 'الفصل', 'الباب', 'مقدمة', 'تمهيد', 'ملحق', 'تعريفات', 'التعريفات',
        ];

        foreach ($prefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return true;
            }
        }

        return (bool) preg_match('/[:：]\s*$/u', $line);
    }

    /**
     * استجابة تنزيل PDF باسم ملف صحيح الترميز (اسم عربي يحتاج filename* حسب RFC 5987،
     * وإلا ظهر مشوّهاً أو مُستبدلاً في بعض المتصفحات).
     */
    public static function pdfDownloadResponse(string $bytes, string $filename)
    {
        $asciiFallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'document.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $filename,
                trim($asciiFallback, '_') ?: 'document.pdf',
            ),
        ]);
    }

    /**
     * بايتات PDF بجودة الطباعة: Chromium من قالب الطباعة، وعند تعذّره يتراجع
     * للمولّد البديل (DomPDF) الذي يمرّره المستدعي — التصدير لا يفشل أبداً.
     *
     * @param  callable(): string  $dompdfFallback
     * @param  array{landscape?: bool}  $options
     */
    public static function printQualityBytes(string $printView, array $data, callable $dompdfFallback, array $options = []): string
    {
        $bytes = ChromiumPdfRenderer::renderViewToPdf($printView, $data, $options);

        return ($bytes !== null && $bytes !== '') ? $bytes : $dompdfFallback();
    }

    /**
     * تنزيل PDF بجودة الطباعة: يولّد من قالب الطباعة HTML عبر Chromium
     * (نفس الشكل الذي يراه المستخدم في المتصفح)، وعند تعذّره يتراجع تلقائياً
     * إلى DomPDF بقالبه المخصص — التصدير لا يفشل أبداً.
     *
     * @param  string  $printView  قالب الطباعة الجميل (يُغذّى لـ Chromium)
     * @param  string  $fallbackView  قالب DomPDF الكلاسيكي (خطة بديلة)
     * @param  array{landscape?: bool, paper?: string, orientation?: string}  $options
     */
    public static function downloadPrintQualityPdf(
        string $printView,
        array $data,
        string $fallbackView,
        string $filename,
        array $options = [],
    ) {
        $filenameBase = preg_replace('/\.pdf$/i', '', $filename) ?: 'export';
        $filename = function_exists('branding')
            ? branding()->exportFilename($filenameBase, 'pdf')
            : $filenameBase.'.pdf';

        // قالب الطباعة يتوقع هذه الحقول (يضبطها مسار format=print عادةً)
        $data['autoprint'] = false;
        $data['doc_context_label'] = 'وثيقة PDF';
        $data['office_name'] ??= (string) (function_exists('branding') ? branding()->displayName() : 'Default Company');
        $data['generatedAt'] ??= now()->format('Y-m-d H:i');
        $data['export_date'] ??= now()->format('Y-m-d');
        $data['logo_data_uri'] ??= self::logoDataUri();

        $bytes = ChromiumPdfRenderer::renderViewToPdf($printView, $data, [
            'landscape' => (bool) ($options['landscape'] ?? false),
        ]);

        if ($bytes !== null) {
            return self::pdfDownloadResponse($bytes, $filename);
        }

        return self::generatePdf(
            $fallbackView,
            $data,
            (string) ($options['paper'] ?? 'a4'),
            (string) ($options['orientation'] ?? 'portrait'),
        )->download($filename);
    }

    /**
     * Generate PDF from HTML view with standard settings
     *
     * @param  bool  $reshapeNestedStrings  عند false: لا يُعاد تشكيل النصوص داخل المصفوفات (يُفضَّل مع خط Amiri + @arabic في القالب لتجنّب انعكاس/ازدواجية utf8Glyphs).
     */
    public static function generatePdf(string $viewPath, array $data, string $paper = 'a4', string $orientation = 'portrait', bool $reshapeNestedStrings = true)
    {
        $reshapedData = $data;
        $reshapedData['generatedAt'] = now()->format('Y-m-d H:i');
        $reshapedData['office_name'] = $reshapedData['office_name']
            ?? (string) (function_exists('branding') ? branding()->displayName() : 'Default Company');

        if (empty($reshapedData['logo_data_uri'])) {
            $reshapedData['logo_data_uri'] = self::logoDataUri();
        }
        if (empty($reshapedData['logoDataUri'])) {
            $reshapedData['logoDataUri'] = $reshapedData['logo_data_uri'] ?? self::logoDataUri();
        }

        $html = View::make($viewPath, $reshapedData)->render();

        return self::loadPdfFromHtml($html, $paper, $orientation);
    }

    /**
     * تشكيل العربي مركزياً على HTML النهائي قبل DomPDF.
     *
     * DomPDF لا يطبّق خوارزمية BiDi ولا ربط الحروف العربية، فأي نص عربي خام يظهر
     * معكوساً ومتقطعاً. بدل الاعتماد على انضباط كل قالب (تغليف كل سطر يدوياً)،
     * نمشّط عقد النص في الـ DOM مرة واحدة ونطبّق utf8Glyphs على العربي فقط —
     * فتُصلح كل قوالب PDF الحالية والمستقبلية من نقطة واحدة.
     */
    public static function shapeHtmlForDompdf(string $html): string
    {
        if (! preg_match('/\p{Arabic}/u', $html)) {
            return $html;
        }

        try {
            $previousErrors = libxml_use_internal_errors(true);
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $loaded = $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
            if (! $loaded) {
                return $html;
            }

            foreach ($dom->childNodes as $child) {
                if ($child->nodeType === XML_PI_NODE) {
                    $dom->removeChild($child);
                    break;
                }
            }
            $dom->encoding = 'UTF-8';

            // title يبقى بترتيبه المنطقي (بيانات وصفية يعرضها قارئ PDF بشكل صحيح بدون تشكيل)
            $xpath = new \DOMXPath($dom);
            $textNodes = $xpath->query('//text()[not(ancestor::style) and not(ancestor::script) and not(ancestor::title)]');
            foreach ($textNodes as $node) {
                $text = (string) $node->nodeValue;
                if ($text !== '' && preg_match('/\p{Arabic}/u', $text)) {
                    $node->nodeValue = self::dompdfArabic($text);
                }
            }

            return $dom->saveHTML() ?: $html;
        } catch (\Throwable) {
            return $html;
        }
    }

    /**
     * نقطة التحميل الموحدة لكل PDF في النظام: تشكيل عربي + إعدادات DomPDF القياسية.
     */
    public static function loadPdfFromHtml(string $html, string $paper = 'a4', string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        $pdf = Pdf::loadHTML(self::shapeHtmlForDompdf($html));
        $pdf->setPaper($paper, $orientation);
        self::configureDompdfInstance($pdf);

        return $pdf;
    }

    /**
     * Standard DomPDF options (fonts, HTML5, Amiri) for any loadHTML() usage.
     */
    public static function configureDompdfInstance(object $pdf): void
    {
        $pdf->setOption('enable-local-file-access', true);
        $pdf->setOption('isHtml5ParserEnabled', true);
        $pdf->setOption('isRemoteEnabled', true);
        $pdf->setOption('default_font', 'Amiri');
    }
}
