<?php

namespace App\Services\Resilience;

/**
 * Detect overload conditions. When under pressure, callers can degrade non-critical features.
 * Does not use DB or Redis; safe to call from any context.
 */
final class LoadAwareness
{
    public function isUnderMemoryPressure(): bool
    {
        $threshold = (int) config('resilience.overload.memory_threshold_bytes', 0);
        if ($threshold <= 0) {
            return false;
        }
        try {
            return memory_get_usage(true) >= $threshold;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function isForceDegraded(): bool
    {
        return (bool) config('resilience.overload.force_degraded', false);
    }

    /**
     * Whether to skip heavy/non-critical operations (e.g. when degraded or under load).
     */
    public function shouldSkipHeavyOperations(): bool
    {
        if ($this->isForceDegraded()) {
            return true;
        }
        if (! config('resilience.overload.skip_heavy_when_degraded', true)) {
            return false;
        }

        return $this->isUnderMemoryPressure() || $this->isLoadAverageHigh();
    }

    /**
     * True when 1-minute load average per CPU core exceeds configured threshold (Linux only).
     */
    public function isLoadAverageHigh(): bool
    {
        $threshold = (float) config('resilience.overload.load_avg_per_core_threshold', 0);
        if ($threshold <= 0) {
            return false;
        }

        $avg = @sys_getloadavg();
        if (! is_array($avg) || ! isset($avg[0])) {
            return false;
        }

        $cores = $this->detectCpuCoreCount();
        $perCore = $cores > 0 ? ($avg[0] / $cores) : $avg[0];

        return $perCore >= $threshold;
    }

    private function detectCpuCoreCount(): int
    {
        if (is_readable('/proc/cpuinfo')) {
            $n = substr_count((string) file_get_contents('/proc/cpuinfo'), 'processor');

            return max(1, $n);
        }

        $env = (int) getenv('NUMBER_OF_PROCESSORS');

        return max(1, $env);
    }
}
