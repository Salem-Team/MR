<?php

namespace App\Services\ErpBrain;

use Illuminate\Support\Facades\Cache;

/**
 * Phase 6 — System Performance Optimization.
 * Recommends and applies lightweight optimizations (cache clear, etc.).
 */
class PerformanceOptimizer
{
    public function run(): array
    {
        $recommendations = [];
        $applied = [];

        if (config('erp_brain.enabled', true)) {
            $this->recommendCacheWarmup($recommendations);
        }

        return [
            'recommendations' => $recommendations,
            'applied' => $applied,
        ];
    }

    protected function recommendCacheWarmup(array &$recommendations): void
    {
        $key = 'app_permission_slugs';
        if (! Cache::has($key)) {
            $recommendations[] = 'Consider warming permission cache (e.g. visit a page that loads RBAC).';
        }
    }
}
