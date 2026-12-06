<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SystemHealthWatchCommand extends Command
{
    protected $signature = 'system:health-watch {url? : Full URL to GET (default: OBSERVABILITY_HEALTH_WATCH_URL or APP_URL/api/health)}';

    protected $description = 'Probe /api/health; log failure and optionally run self-healing (for cron every minute).';

    public function handle(): int
    {
        $url = $this->argument('url');
        if ($url) {
            $url = (string) $url;
            if (! str_starts_with($url, 'http')) {
                $url = rtrim((string) config('app.url'), '/').'/'.ltrim($url, '/');
            }
        } else {
            $url = (string) config('observability.health_watch_url', '')
                ?: rtrim((string) config('app.url'), '/').'/api/health';
        }

        if (! str_starts_with($url, 'http')) {
            $this->error('Invalid health URL. Set APP_URL or OBSERVABILITY_HEALTH_WATCH_URL or pass a full http(s) URL.');

            return self::FAILURE;
        }

        try {
            $response = Http::timeout(15)->acceptJson()->get($url);
            $json = $response->json();
            // Accept both full payload (database=connected) and minimal production response ({status:ok} only).
            // A missing "database" key means the endpoint returns a lightweight OK — treat as healthy.
            // An explicit "database"!="connected" means a real DB problem — treat as failure.
            $ok = $response->successful()
                && is_array($json)
                && ($json['status'] ?? '') === 'ok'
                && (! array_key_exists('database', $json) || $json['database'] === 'connected');
        } catch (\Throwable $e) {
            $this->watchFailed($url, 'HTTP error: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $ok) {
            $this->watchFailed($url, 'Bad payload or non-OK status: '.json_encode($json ?? []));

            return self::FAILURE;
        }

        $this->info('Health OK: '.$url);

        return self::SUCCESS;
    }

    private function watchFailed(string $url, string $detail): void
    {
        Log::channel('single')->error('system:health-watch failed', ['url' => $url, 'detail' => $detail]);
        if (class_exists(\App\Services\ObservabilityService::class)) {
            \App\Services\ObservabilityService::evaluateAlert(
                'health_watch',
                'critical',
                'فشل فحص الصحة الدوري',
                $detail,
                ['url' => $url]
            );
        }
        if (config('observability.health_watch_self_heal', false)) {
            try {
                Artisan::call('queue:restart');
            } catch (\Throwable $e) {
                Log::channel('single')->warning('health-watch queue:restart failed', ['exception' => $e->getMessage()]);
            }
            try {
                Artisan::call('config:clear');
                Artisan::call('cache:clear');
            } catch (\Throwable $e) {
                Log::channel('single')->warning('health-watch cache clear failed', ['exception' => $e->getMessage()]);
            }
            if (class_exists(\App\Services\Resilience\SelfHealingOrchestrator::class) && config('self_healing.enabled', false)) {
                try {
                    app(\App\Services\Resilience\SelfHealingOrchestrator::class)->run();
                } catch (\Throwable $e) {
                    Log::channel('single')->warning('health-watch self-healing run failed', ['exception' => $e->getMessage()]);
                }
            }
        }
    }
}
