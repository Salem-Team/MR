<?php

declare(strict_types=1);

namespace App\Support\Exports;

use App\Support\Pdf\PdfExportHelper;
use Barryvdh\DomPDF\PDF as DomPdfInstance;

/**
 * PDF لقوائم التصدير المهيكلة — مشترك بين الطابور والتحميل الفوري.
 */
final class StructuredListPdfBuilder
{
    /**
     * @param  array<string, mixed>  $data  مخرجات ‎StructuredListExportService::resolve‎
     */
    public static function makePdf(array $data): DomPdfInstance
    {
        $generatedAt = system_datetime(now());
        $html = view('exports.table-pdf', [
            'title' => $data['title'],
            'columns' => $data['columns'],
            'columnWidths' => $data['columnWidths'] ?? [],
            'columnClasses' => $data['columnClasses'] ?? [],
            'rows' => $data['rows'],
            'filters' => array_filter($data['filters'] ?? []),
            'generatedAt' => $generatedAt,
            'companyName' => function_exists('branding') ? branding()->displayName() : (string) config('export.company_name', 'Default Company'),
            'companyTagline' => config('export.company_tagline'),
            'primaryColor' => function_exists('branding') ? branding()->primaryColor() : '#475569',
            'footerNote' => config('export.footer_note'),
            'logoDataUri' => PdfExportHelper::logoDataUri(),
        ])->render();

        return PdfExportHelper::loadPdfFromHtml($html, 'a4', 'landscape');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function saveToPath(array $data, string $fullPath): void
    {
        $pdf = self::makePdf($data);
        $dir = dirname($fullPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $pdf->save($fullPath);
    }
}
