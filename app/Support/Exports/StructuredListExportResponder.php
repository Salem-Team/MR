<?php

declare(strict_types=1);

namespace App\Support\Exports;

use App\Exports\SimpleTableExport;
use App\Jobs\ExportListPdfJob;
use App\Services\Export\StructuredListExportService;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Queue\ExportHeavyJobConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDF (فوري حتى ‎sync_pdf_max_rows‎ أو في الخلفية)، CSV، XLSX، وطباعة للقوائم المهيكلة.
 */
final class StructuredListExportResponder
{
    /**
     * @param  list<string>  $onlyParams  Request keys passed to the list resolver
     */
    public static function respond(
        Request $request,
        string $kind,
        array $onlyParams,
        string $reportTitle,
        string $successPdfMessage,
    ): RedirectResponse|Response|StreamedResponse|BinaryFileResponse|View {
        return self::run($request, $kind, $request->only($onlyParams), $reportTitle, $successPdfMessage);
    }

    /**
     * @param  array<string, mixed>  $params  Pre-built resolver params (e.g. attendance view_all flag)
     */
    public static function respondUsingParams(
        Request $request,
        string $kind,
        array $params,
        string $reportTitle,
        string $successPdfMessage,
    ): RedirectResponse|Response|StreamedResponse|BinaryFileResponse|View {
        return self::run($request, $kind, $params, $reportTitle, $successPdfMessage);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private static function run(
        Request $request,
        string $kind,
        array $params,
        string $reportTitle,
        string $successPdfMessage,
    ): RedirectResponse|Response|StreamedResponse|BinaryFileResponse|View {
        try {
            $format = strtolower((string) $request->get('format', 'csv'));
            $allowed = ['pdf', 'csv', 'excel', 'xlsx', 'print'];

            if (! in_array($format, $allowed, true)) {
                return redirect()->back()->with('error', __('exports.invalid_format'));
            }

            $userId = (int) $request->user()->id;
            $service = app(StructuredListExportService::class);

            if ($format === 'pdf') {
                if ($request->boolean('queue')) {
                    $pending = ExportListPdfJob::dispatchAfterResponse($kind, $params, $userId, $reportTitle);
                    if ($conn = ExportHeavyJobConnection::forDispatchAfterResponse()) {
                        $pending->onConnection($conn);
                    }

                    return redirect()->back()->with('success', $successPdfMessage);
                }

                $data = $service->resolve($kind, $params, $userId);
                if ($data === null) {
                    return ExportUserFeedback::redirectBackWithExportFailure($request, __('exports.unsupported_type'));
                }

                if (! isset($data['rows']) || count($data['rows']) === 0) {
                    return ExportUserFeedback::redirectBackWithExportFailure(
                        $request,
                        __('exports.no_data'),
                        __('exports.no_export_title'),
                    );
                }

                $rowCount = count($data['rows']);
                $syncMax = max(1, (int) config('export.sync_pdf_max_rows', 2000));

                if ($rowCount <= $syncMax) {
                    $pdf = StructuredListPdfBuilder::makePdf($data);
                    $baseName = preg_replace('/\.pdf$/i', '', (string) ($data['filename'] ?? $kind.'_export')) ?: $kind.'_export';
                    $filename = function_exists('branding')
                        ? branding()->exportFilename($baseName, 'pdf')
                        : ((preg_replace('/[^\pL\pN\-_\.\s]/u', '_', $baseName) ?: 'export').'.pdf');

                    return response()->streamDownload(
                        static function () use ($pdf): void {
                            echo $pdf->output();
                        },
                        $filename,
                        ['Content-Type' => 'application/pdf'],
                    );
                }

                $pending = ExportListPdfJob::dispatchAfterResponse($kind, $params, $userId, $reportTitle);
                if ($conn = ExportHeavyJobConnection::forDispatchAfterResponse()) {
                    $pending->onConnection($conn);
                }

                return redirect()->back()->with('success', $successPdfMessage);
            }

            $data = $service->resolve($kind, $params, $userId);
            if ($data === null) {
                return ExportUserFeedback::redirectBackWithExportFailure($request, __('exports.unsupported_type'));
            }

            if (! isset($data['rows']) || count($data['rows']) === 0) {
                return ExportUserFeedback::redirectBackWithExportFailure(
                    $request,
                    __('exports.no_data'),
                    __('exports.no_export_title'),
                );
            }

            $baseName = preg_replace('/\.pdf$/i', '', (string) ($data['filename'] ?? $kind.'_export')) ?: $kind.'_export';

            if ($format === 'print') {
                return response()->view('exports.table-print', [
                    'title' => $data['title'],
                    'columns' => $data['columns'],
                    'columnWidths' => $data['columnWidths'] ?? [],
                    'columnClasses' => $data['columnClasses'] ?? [],
                    'rows' => $data['rows'],
                    'filters' => $data['filters'] ?? [],
                    'generatedAt' => system_datetime(now()),
                    'companyName' => function_exists('branding') ? branding()->displayName() : config('export.company_name'),
                    'companyTagline' => config('export.company_tagline'),
                    'logoUrl' => PdfExportHelper::publicLogoAssetUrl(),
                    'logoDataUri' => PdfExportHelper::logoDataUri(),
                    'primaryColor' => function_exists('branding') ? branding()->primaryColor() : '#475569',
                    'footerNote' => config('export.footer_note'),
                ]);
            }

            if (in_array($format, ['excel', 'xlsx'], true)) {
                $filename = function_exists('branding')
                    ? branding()->exportFilename($baseName, 'xlsx')
                    : $baseName.'.xlsx';

                return Excel::download(
                    new SimpleTableExport($data['columns'], $data['rows'], $data['title']),
                    $filename
                );
            }

            $csv = CsvExporter::build($data['columns'], $data['rows']);
            $filename = function_exists('branding')
                ? branding()->exportFilename($baseName, 'csv')
                : $baseName.'.csv';

            return CsvExporter::downloadResponse($filename, $csv, 'text/csv; charset=UTF-8');
        } catch (\Throwable $e) {
            Log::error('Structured list export failed', [
                'kind' => $kind,
                'format' => (string) $request->get('format', 'csv'),
                'user_id' => optional($request->user())->id,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'تعذر تنفيذ التصدير حالياً. تم تسجيل الخطأ وسيتم معالجته.');
        }
    }
}
