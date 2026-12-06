<?php

namespace App\Jobs;

use App\Enums\NotificationPriority;
use App\Exceptions\FinanceReportEmptyExportException;
use App\Exports\CustodyReportExport;
use App\Models\User;
use App\Services\ComprehensiveReportService;
use App\Services\Finance\FinanceReportFileGenerator;
use App\Services\NotificationService;
use App\Support\Exports\ExportUserFeedback;
use App\Support\Queue\ExportTenantContext;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Queued report export: generates Excel/PDF in background, stores file, notifies user with download link.
 * Prevents blocking HTTP request and timeouts under load.
 */
class ExportReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(
        public string $kind,
        public array $params,
        public int $userId,
        public string $reportTitle,
    ) {
        $this->onQueue('default');
    }

    public function handle(
        ComprehensiveReportService $comprehensiveReportService,
    ): void {
        ExportTenantContext::run($this->userId, function (?User $user) use ($comprehensiveReportService): void {
            if (! $user) {
                Log::warning('ExportReportJob: user not found', ['user_id' => $this->userId]);

                return;
            }

            try {
                if ($this->kind === 'custody_excel') {
                    $result = $this->runCustodyExport($comprehensiveReportService);
                } else {
                    $result = app(FinanceReportFileGenerator::class)->generateFromParams($this->params);
                }

                $path = $result['path'] ?? null;
                $requestedFilename = (string) ($result['filename'] ?? 'report.xlsx');
                $extension = strtolower((string) pathinfo($requestedFilename, PATHINFO_EXTENSION)) ?: 'xlsx';
                $filenameBase = (string) pathinfo($requestedFilename, PATHINFO_FILENAME);
                $filename = branding()->exportFilename($filenameBase ?: 'report', $extension);

                if (! $path || ! is_file($path)) {
                    NotificationService::error(
                        $user,
                        'فشل التصدير',
                        'لم يتم إنشاء الملف. يرجى المحاولة مرة أخرى.',
                        null,
                        null,
                        NotificationPriority::HIGH->value,
                        ExportUserFeedback::failedMeta(),
                    );

                    return;
                }

                $token = Str::random(64);
                $cacheKey = 'export_dl_'.$token;
                Cache::put($cacheKey, [
                    'path' => $path,
                    'filename' => $filename,
                ], 3600);

                $downloadUrl = route('exports.download', ['token' => $token]);

                NotificationService::notify(
                    $user,
                    'success',
                    'التقرير جاهز',
                    "تم إعداد التقرير: {$this->reportTitle}. انقر لتحميله.",
                    $downloadUrl,
                    'تحميل',
                    [
                        'category' => 'export',
                        'event' => 'export_complete',
                        'export_token' => $token,
                    ],
                );
            } catch (FinanceReportEmptyExportException $e) {
                NotificationService::error(
                    $user,
                    __('exports.no_export_title'),
                    $e->getMessage(),
                    null,
                    null,
                    NotificationPriority::HIGH->value,
                    ExportUserFeedback::failedMeta(),
                );
            } catch (\Throwable $e) {
                Log::error('ExportReportJob failed', [
                    'kind' => $this->kind,
                    'user_id' => $this->userId,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                NotificationService::error(
                    $user,
                    'فشل التصدير',
                    'حدث خطأ أثناء إعداد التقرير. يرجى المحاولة لاحقاً.',
                    null,
                    null,
                    NotificationPriority::HIGH->value,
                    ExportUserFeedback::failedMeta(),
                );
            }
        });
    }

    /** @return array{path: string|null, filename: string} */
    private function runCustodyExport(ComprehensiveReportService $service): array
    {
        $startDate = isset($this->params['start_date']) ? Carbon::parse($this->params['start_date']) : null;
        $endDate = isset($this->params['end_date']) ? Carbon::parse($this->params['end_date']) : null;
        $branchId = isset($this->params['branch_id']) ? (int) $this->params['branch_id'] : null;
        $employeeId = isset($this->params['employee_id']) ? (int) $this->params['employee_id'] : null;

        $data = $service->getCustodyReport($startDate, $endDate, $branchId, $employeeId);
        $export = new CustodyReportExport($data);
        $name = Str::uuid().'.xlsx';
        $relativePath = 'exports/'.$name;
        Excel::store($export, $relativePath, 'local', \Maatwebsite\Excel\Excel::XLSX);
        $fullPath = Storage::disk('local')->path($relativePath);
        $filename = $this->params['filename'] ?? 'custody_report_'.now()->format('Y-m-d').'.xlsx';

        return ['path' => is_file($fullPath) ? $fullPath : null, 'filename' => $filename];
    }
}
