<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Self-diagnostics: check routes, DB, cache, and generate a health report.
 */
class ObservabilityDiagnosticsCommand extends Command
{
    protected $signature = 'observability:diagnose {--json : Output as JSON}';

    protected $description = 'Run system diagnostics and output a health report';

    public function handle(): int
    {
        $report = [
            'timestamp' => now()->toIso8601String(),
            'checks' => [],
            'healthy' => true,
        ];

        $report['checks']['database'] = $this->checkDatabase();
        if (($report['checks']['database']['status'] ?? '') !== 'ok') {
            $report['healthy'] = false;
        }

        $report['checks']['cache'] = $this->checkCache();
        if (($report['checks']['cache']['status'] ?? '') !== 'ok') {
            $report['healthy'] = false;
        }

        $report['checks']['storage'] = $this->checkStorage();
        $report['checks']['routes'] = $this->checkRoutes();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $report['healthy'] ? self::SUCCESS : self::FAILURE;
        }

        $this->info('=== تقرير تشخيص النظام ===');
        foreach ($report['checks'] as $name => $check) {
            $status = $check['status'] ?? 'unknown';
            $this->line(sprintf('[%s] %s: %s', $status === 'ok' ? 'OK' : 'FAIL', $name, $check['message'] ?? $status));
        }
        $this->newLine();
        $this->info($report['healthy'] ? 'النظام سليم.' : 'هناك مشاكل. راجع التقرير أعلاه.');

        return $report['healthy'] ? self::SUCCESS : self::FAILURE;
    }

    private function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();
            DB::connection()->getDatabaseName();

            return ['status' => 'ok', 'message' => 'اتصال قاعدة البيانات يعمل'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkCache(): array
    {
        try {
            $key = 'diagnostics_'.uniqid('', true);
            \Illuminate\Support\Facades\Cache::put($key, 1, 10);
            $ok = \Illuminate\Support\Facades\Cache::get($key) === 1;
            \Illuminate\Support\Facades\Cache::forget($key);

            return ['status' => $ok ? 'ok' : 'error', 'message' => $ok ? 'الكاش يعمل' : 'فشل القراءة/الكتابة'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkStorage(): array
    {
        $path = storage_path('app');
        $writable = is_writable($path);

        return ['status' => $writable ? 'ok' : 'error', 'message' => $writable ? 'التخزين قابل للكتابة' : 'التخزين غير قابل للكتابة'];
    }

    private function checkRoutes(): array
    {
        try {
            $count = count(Route::getRoutes());

            return ['status' => 'ok', 'message' => "عدد المسارات: {$count}"];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
