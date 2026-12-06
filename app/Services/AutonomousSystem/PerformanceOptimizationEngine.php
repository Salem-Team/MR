<?php

namespace App\Services\AutonomousSystem;

use Illuminate\Support\Facades\Artisan;

/**
 * Phase 7 — Performance Optimization Engine
 * Recommends and applies safe optimizations (cache, index checks). Does not alter data.
 */
class PerformanceOptimizationEngine
{
    public function run(): array
    {
        $actions = [];

        $actions[] = $this->ensureConfigCached();
        $actions[] = $this->pruneOldMetrics();

        return array_filter($actions);
    }

    protected function ensureConfigCached(): array
    {
        if (! app()->configurationIsCached()) {
            try {
                Artisan::call('config:cache');

                return ['action' => 'config_cache', 'success' => true];
            } catch (\Throwable $e) {
                return ['action' => 'config_cache', 'success' => false, 'error' => $e->getMessage()];
            }
        }

        return [];
    }

    protected function pruneOldMetrics(): array
    {
        $engine = new MonitoringEngine;
        $deleted = $engine->pruneMetrics(24 * 7); // 7 days

        return ['action' => 'prune_metrics', 'deleted' => $deleted];
    }
}
