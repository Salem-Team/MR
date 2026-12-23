<?php

namespace App\Services\AiErpBrain;

use App\Support\Platform\Tenancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 — System Health Monitoring.
 * Checks API/database performance, error logs, failed requests, slow queries.
 */
class SystemHealthService
{
    protected array $results = [];

    protected int $slowQueryThresholdMs = 500;

    public function run(): array
    {
        $this->results = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'storage' => $this->checkStorage(),
            'recent_errors' => $this->getRecentLogErrors(),
        ];

        return $this->results;
    }

    public function getResults(): array
    {
        return $this->results;
    }

    protected function checkDatabase(): array
    {
        $out = ['ok' => true, 'latency_ms' => null, 'error' => null];
        try {
            $start = microtime(true);
            DB::connection()->getPdo();
            DB::select('SELECT 1');
            $out['latency_ms'] = round((microtime(true) - $start) * 1000);
            if ($out['latency_ms'] > $this->slowQueryThresholdMs) {
                $out['ok'] = false;
                $out['warning'] = 'Database response slow';
            }
        } catch (\Throwable $e) {
            $out['ok'] = false;
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    protected function checkCache(): array
    {
        $out = ['ok' => true, 'driver' => config('cache.default'), 'error' => null];
        try {
            $key = 'ai_brain_health_check_'.time();
            Cache::put($key, 1, 10);
            if (Cache::get($key) !== 1) {
                $out['ok'] = false;
                $out['error'] = 'Cache read/write failed';
            }
            Cache::forget($key);
        } catch (\Throwable $e) {
            $out['ok'] = false;
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    protected function checkStorage(): array
    {
        $out = ['ok' => true, 'writable' => false, 'error' => null];
        try {
            $path = storage_path('app');
            $out['writable'] = is_writable($path);
            if (! $out['writable']) {
                $out['ok'] = false;
                $out['error'] = 'Storage app directory not writable';
            }
        } catch (\Throwable $e) {
            $out['ok'] = false;
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    protected function getRecentLogErrors(): array
    {
        // The log file is shared by every company on the server.
        if (Tenancy::current() !== null) {
            return ['count' => 0, 'last_line' => null];
        }
        $logPath = storage_path('logs/laravel.log');
        $count = 0;
        $lastLine = null;
        if (! is_file($logPath) || ! is_readable($logPath)) {
            return ['count' => 0, 'last_line' => null];
        }
        try {
            $lines = [];
            $handle = fopen($logPath, 'r');
            if ($handle) {
                while (($line = fgets($handle)) !== false) {
                    $lines[] = $line;
                    if (count($lines) > 500) {
                        array_shift($lines);
                    }
                }
                fclose($handle);
            }
            $recent = array_slice($lines, -200);
            foreach ($recent as $line) {
                if (stripos($line, '.ERROR') !== false || stripos($line, 'Exception') !== false) {
                    $count++;
                    $lastLine = strlen($line) > 200 ? substr($line, 0, 200).'...' : $line;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('AI Brain: could not read log file', ['error' => $e->getMessage()]);
        }

        return ['count' => $count, 'last_line' => $lastLine];
    }
}
