<?php

namespace App\Http\Traits;

use App\Exports\SimpleTableExport;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** تصدير جدول إلى Excel أو PDF حسب format في الطلب. */
trait ExportsTable
{
    /** @param  array<int, string>  $columns */
    protected function exportTable(Request $request, string $title, string $file, array $columns, iterable $rows, array $filters = []): Response
    {
        $format = $request->validate(['format' => 'nullable|in:xlsx,pdf'])['format'] ?? 'xlsx';
        $rows = collect($rows)->map(fn ($r) => array_values($r))->values()->all();

        if ($format === 'pdf') { // DomPDF يرسم الأعمدة من الشمال، فنعكسها ليبدأ الجدول من اليمين
            [$columns, $rows, $filters] = [array_reverse($columns), array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? number_format($v, 2) : $v, array_reverse($r)), $rows), array_reverse($filters)];
        }

        return $format === 'xlsx'
            ? Excel::download(new SimpleTableExport($columns, $rows, $title), "{$file}.xlsx")
            : PdfExportHelper::generatePdf('exports.table-pdf', ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'filters' => $filters], 'a4', 'landscape')->download("{$file}.pdf");
    }
}
