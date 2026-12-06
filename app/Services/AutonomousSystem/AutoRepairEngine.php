<?php

namespace App\Services\AutonomousSystem;

use App\Models\AutonomousSystemAlert;
use App\Models\AutonomousSystemRepairLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 6 — Automatic Problem Repair
 * Applies safe fixes only (cache clear, config refresh). Never modifies business data.
 */
class AutoRepairEngine
{
    public function run(): array
    {
        $applied = [];
        $openAlerts = AutonomousSystemAlert::open()->get();

        foreach ($openAlerts as $alert) {
            $fix = $this->suggestFix($alert);
            if ($fix && $fix['safe']) {
                $result = $this->applyFix($fix, $alert);
                if ($result['success']) {
                    $applied[] = $result;
                    $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
                }
            }
        }

        return $applied;
    }

    protected function suggestFix(AutonomousSystemAlert $alert): ?array
    {
        if ($alert->category === 'performance' && str_contains(strtolower($alert->title), 'cache')) {
            return ['action' => 'cache_clear', 'safe' => true];
        }
        if ($alert->category === 'error_detection' && str_contains(strtolower($alert->title), 'route')) {
            return ['action' => 'route_cache_clear', 'safe' => true];
        }

        return null;
    }

    protected function applyFix(array $fix, AutonomousSystemAlert $alert): array
    {
        $before = [];
        $after = [];
        $success = false;

        try {
            if (in_array($fix['action'], ['cache_clear', 'route_cache_clear'], true)
                && ! config('self_healing.allow_legacy_aggressive_cache_flush', false)) {
                AutonomousSystemRepairLog::create([
                    'action' => 'skipped',
                    'target_type' => $fix['action'],
                    'target_id' => (string) $alert->id,
                    'description' => 'إصلاح تلقائي مرفوض: تعطيل مسح الكاش الواسع (SELF_HEALING_ALLOW_LEGACY_CACHE_FLUSH=false).',
                    'before' => ['alert_title' => $alert->title],
                    'after' => null,
                    'success' => false,
                    'triggered_by_alert_id' => $alert->id,
                ]);

                return [
                    'action' => $fix['action'],
                    'alert_id' => $alert->id,
                    'success' => false,
                ];
            }

            if ($fix['action'] === 'cache_clear') {
                $before = ['cache_driver' => config('cache.default')];
                Cache::flush();
                Artisan::call('config:clear');
                $after = ['cache_cleared' => true];
                $success = true;
            }
            if ($fix['action'] === 'route_cache_clear') {
                Artisan::call('route:clear');
                Artisan::call('config:clear');
                $after = ['route_config_cleared' => true];
                $success = true;
            }

            AutonomousSystemRepairLog::create([
                'action' => 'fix_applied',
                'target_type' => $fix['action'],
                'target_id' => (string) $alert->id,
                'description' => "إصلاح تلقائي: {$fix['action']} بسبب التنبيه: {$alert->title}",
                'before' => $before,
                'after' => $after,
                'success' => $success,
                'triggered_by_alert_id' => $alert->id,
            ]);
        } catch (\Throwable $e) {
            AutonomousSystemRepairLog::create([
                'action' => 'fix_applied',
                'target_type' => $fix['action'],
                'target_id' => (string) $alert->id,
                'description' => 'فشل الإصلاح: '.$e->getMessage(),
                'before' => $before,
                'after' => null,
                'success' => false,
                'triggered_by_alert_id' => $alert->id,
            ]);
        }

        return [
            'action' => $fix['action'],
            'alert_id' => $alert->id,
            'success' => $success,
        ];
    }
}
