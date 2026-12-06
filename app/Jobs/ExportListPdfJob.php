<?php

namespace App\Jobs;

use App\Enums\NotificationPriority;
use App\Models\User;
use App\Services\Export\StructuredListExportService;
use App\Services\NotificationService;
use App\Support\Exports\ExportUserFeedback;
use App\Support\Exports\StructuredListPdfBuilder;
use App\Support\Queue\ExportTenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Queued list PDF export. Data resolution is shared with CSV/XLSX via StructuredListExportService.
 */
class ExportListPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public string $kind,
        public array $params,
        public int $userId,
        public string $reportTitle,
    ) {
        $this->onQueue('default');
    }

    public function handle(StructuredListExportService $listExportService): void
    {
        ExportTenantContext::run($this->userId, function (?User $user) use ($listExportService): void {
            if (! $user) {
                Log::warning('ExportListPdfJob: user not found', ['user_id' => $this->userId]);

                return;
            }

            try {
                $data = $listExportService->resolve($this->kind, $this->params, $this->userId);
                if (! $data) {
                    NotificationService::error(
                        $user,
                        'فشل التصدير',
                        'نوع التقرير غير مدعوم.',
                        null,
                        null,
                        NotificationPriority::HIGH->value,
                        ExportUserFeedback::failedMeta(),
                    );

                    return;
                }

                if (empty($data['rows'])) {
                    NotificationService::error(
                        $user,
                        __('exports.pdf_queue_empty_title'),
                        __('exports.pdf_queue_empty_body'),
                        null,
                        null,
                        NotificationPriority::HIGH->value,
                        ExportUserFeedback::failedMeta(),
                    );

                    return;
                }

                $name = Str::uuid().'.pdf';
                $relativePath = 'exports/'.$name;
                $fullPath = Storage::disk('local')->path($relativePath);
                StructuredListPdfBuilder::saveToPath($data, $fullPath);

                if (! is_file($fullPath)) {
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

                $requestedFilename = $data['filename'] ?? $this->kind.'_'.now()->format('Y-m-d_H-i-s').'.pdf';
                $filenameBase = preg_replace('/\.pdf$/i', '', (string) $requestedFilename) ?: 'export';
                $filename = branding()->exportFilename($filenameBase, 'pdf');

                $token = Str::random(64);
                $cacheKey = 'export_dl_'.$token;
                Cache::put($cacheKey, [
                    'path' => $fullPath,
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
            } catch (\Throwable $e) {
                Log::error('ExportListPdfJob failed', [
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
}
