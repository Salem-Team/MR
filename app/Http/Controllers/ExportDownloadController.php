<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One-time download of a queued export file. Token is stored in cache by ExportReportJob.
 */
class ExportDownloadController extends Controller
{
    public function __invoke(Request $request, string $token): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        try {
            $cacheKey = 'export_dl_'.$token;
            $payload = Cache::get($cacheKey);

            if (! $payload || ! is_array($payload) || empty($payload['path']) || ! is_file($payload['path'])) {
                $msg = 'رابط التحميل منتهي أو غير صالح.';
                if ($request->user()) {
                    return redirect()->route('dashboard')->with('error', $msg);
                }

                return redirect('/')->with('error', $msg);
            }

            $path = $payload['path'];
            $filename = $payload['filename'] ?? 'export.xlsx';

            Cache::forget($cacheKey);

            $lower = strtolower($filename);
            $contentType = match (true) {
                str_ends_with($lower, '.pdf') => 'application/pdf',
                str_ends_with($lower, '.csv') => 'text/csv; charset=UTF-8',
                default => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            };

            return response()->streamDownload(function () use ($path) {
                try {
                    $stream = fopen($path, 'r');
                    if ($stream) {
                        fpassthru($stream);
                        fclose($stream);
                    }
                } finally {
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }
            }, $filename, [
                'Content-Type' => $contentType,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Export download failed', ['token' => $token, 'error' => $e->getMessage()]);
            $msg = 'حدث خطأ أثناء التحميل. يرجى المحاولة لاحقاً.';
            if ($request->user()) {
                return redirect()->route('dashboard')->with('error', $msg);
            }

            return redirect('/')->with('error', $msg);
        }
    }
}
