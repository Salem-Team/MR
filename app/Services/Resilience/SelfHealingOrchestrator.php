<?php

namespace App\Services\Resilience;

use App\Models\AutonomousSystemRepairLog;
use App\Services\ObservabilityService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Rule-based self-healing: detect → classify → safe reversible actions → log.
 * Disabled unless config('self_healing.enabled'). No ML.
 */
final class SelfHealingOrchestrator
{
    private const COOLDOWN_PREFIX = 'self_heal:cooldown:';

    private const REPEAT_PREFIX = 'self_heal:repeat:';

    public function run(): array
    {
        $out = [
            'enabled' => true,
            'actions_taken' => [],
            'skipped' => [],
            'rules_evaluated' => [],
        ];

        if (! config('self_healing.enabled', false)) {
            $out['enabled'] = false;

            return $out;
        }

        if (! config('observability.enabled', true)) {
            $out['skipped'][] = 'observability_disabled';

            return $out;
        }

        $maxActions = max(1, (int) config('self_healing.max_actions_per_run', 3));
        $actionsLeft = $maxActions;

        $rules = [
            'high_error_rate' => fn () => $this->evaluateHighErrorRate(),
            'queue_backlog' => fn () => $this->evaluateQueueBacklog(),
            'db_circuit_open' => fn () => $this->evaluateDbCircuit(),
            'slow_route_spike' => fn () => $this->evaluateSlowRouteSpike(),
        ];

        foreach ($rules as $name => $evaluator) {
            if ($actionsLeft <= 0) {
                break;
            }
            $ruleCfg = config("self_healing.rules.{$name}", []);
            if (empty($ruleCfg['enabled'])) {
                continue;
            }
            $result = $evaluator();
            $out['rules_evaluated'][$name] = $result;
            if (empty($result['triggered'])) {
                continue;
            }
            if ($this->onCooldown($name)) {
                $out['skipped'][] = "cooldown:{$name}";

                continue;
            }
            $applied = $this->applyActions($name, $result);
            foreach ($applied as $row) {
                $out['actions_taken'][] = $row;
                if (! empty($row['consumed_action_slot'])) {
                    $actionsLeft--;
                }
            }
            if (! empty($applied)) {
                $this->setCooldown($name);
                $this->recordRepeat($name);
                $this->maybeEscalateRepeats($name);
            }
        }

        return $out;
    }

    private function evaluateHighErrorRate(): array
    {
        $cfg = config('self_healing.rules.high_error_rate', []);
        $window = max(1, (int) ($cfg['window_minutes'] ?? 5));
        $threshold = max(1, (int) ($cfg['threshold'] ?? 30));
        $sum = ObservabilityService::sumErrorsInLastMinutes($window);

        return [
            'triggered' => $sum >= $threshold,
            'detail' => ['window_minutes' => $window, 'error_count' => $sum, 'threshold' => $threshold],
        ];
    }

    private function evaluateQueueBacklog(): array
    {
        $cfg = config('self_healing.rules.queue_backlog', []);
        $driver = config('queue.default');
        $depth = 0;

        if ($driver === 'redis') {
            $threshold = max(1, (int) ($cfg['threshold_redis'] ?? 500));
            try {
                $connName = config('queue.connections.redis.connection', 'default');
                $queue = config('queue.connections.redis.queue', 'default');
                $redis = \Illuminate\Support\Facades\Redis::connection($connName);
                $depth = (int) $redis->llen('queues:'.$queue);
            } catch (\Throwable $e) {
                return ['triggered' => false, 'detail' => ['error' => $e->getMessage()]];
            }

            return [
                'triggered' => $depth >= $threshold,
                'detail' => ['driver' => 'redis', 'depth' => $depth, 'threshold' => $threshold],
            ];
        }

        if ($driver === 'database' && Schema::hasTable('jobs')) {
            $threshold = max(1, (int) ($cfg['threshold_database'] ?? 500));
            try {
                $depth = (int) DB::table('jobs')->count();
            } catch (\Throwable $e) {
                return ['triggered' => false, 'detail' => ['error' => $e->getMessage()]];
            }

            return [
                'triggered' => $depth >= $threshold,
                'detail' => ['driver' => 'database', 'depth' => $depth, 'threshold' => $threshold],
            ];
        }

        return ['triggered' => false, 'detail' => ['driver' => $driver, 'note' => 'backlog rule skipped for driver']];
    }

    private function evaluateDbCircuit(): array
    {
        $breaker = new DatabaseCircuitBreaker;
        $status = $breaker->status();
        $open = ($status['state'] ?? '') === 'open';

        return [
            'triggered' => $open,
            'detail' => $status,
        ];
    }

    private function evaluateSlowRouteSpike(): array
    {
        $cfg = config('self_healing.rules.slow_route_spike', []);
        $window = max(1, (int) ($cfg['window_minutes'] ?? 5));
        $slowMs = (float) ($cfg['slow_ms'] ?? 3000);
        $minSlow = max(1, (int) ($cfg['min_slow_requests'] ?? 25));
        $count = ObservabilityService::countSlowRequestsInLastMinutes($window, $slowMs);

        return [
            'triggered' => $count >= $minSlow,
            'detail' => [
                'window_minutes' => $window,
                'slow_request_count' => $count,
                'min_slow_requests' => $minSlow,
                'slow_ms' => $slowMs,
            ],
        ];
    }

    private function applyActions(string $rule, array $evaluation): array
    {
        $applied = [];
        $cfg = config("self_healing.rules.{$rule}", []);

        if (! empty($cfg['observability_alert'])) {
            ObservabilityService::evaluateAlert(
                'self_healing',
                'warning',
                'Self-healing: '.$rule,
                json_encode($evaluation['detail'] ?? [], JSON_UNESCAPED_UNICODE),
                ['rule' => $rule, 'detail' => $evaluation['detail'] ?? []]
            );
            $applied[] = ['rule' => $rule, 'action' => 'observability_alert', 'consumed_action_slot' => false];
        }

        if (! empty($cfg['queue_restart'])) {
            try {
                Artisan::call('queue:restart');
                $this->logRepair($rule, 'queue_restart', true, ['detail' => $evaluation['detail'] ?? []]);
                $applied[] = ['rule' => $rule, 'action' => 'queue_restart', 'consumed_action_slot' => true];
            } catch (\Throwable $e) {
                $this->logRepair($rule, 'queue_restart', false, ['error' => $e->getMessage()]);
                Log::channel('single')->warning('SelfHealingOrchestrator queue:restart failed', ['exception' => $e->getMessage()]);
            }
        }

        if ($rule === 'slow_route_spike' && ! empty($cfg['view_clear'])) {
            try {
                Artisan::call('view:clear');
                $this->logRepair($rule, 'view_clear', true, ['detail' => $evaluation['detail'] ?? []]);
                $applied[] = ['rule' => $rule, 'action' => 'view_clear', 'consumed_action_slot' => true];
            } catch (\Throwable $e) {
                $this->logRepair($rule, 'view_clear', false, ['error' => $e->getMessage()]);
            }
        }

        if (empty($applied)) {
            $this->logRepair($rule, 'evaluate_only', true, ['detail' => $evaluation['detail'] ?? []]);
        }

        return $applied;
    }

    private function logRepair(string $rule, string $action, bool $success, array $context): void
    {
        if (! Schema::hasTable('autonomous_system_repair_logs')) {
            return;
        }
        try {
            AutonomousSystemRepairLog::create([
                'action' => $success ? 'fix_applied' : 'fix_failed',
                'target_type' => 'self_healing:'.$rule,
                'target_id' => $action,
                'description' => 'Rule-based self-healing: '.$rule.' → '.$action,
                'before' => null,
                'after' => $context,
                'success' => $success,
                'triggered_by_alert_id' => null,
            ]);
        } catch (\Throwable $e) {
            Log::channel('single')->warning('SelfHealingOrchestrator repair log failed', ['exception' => $e->getMessage()]);
        }
    }

    private function onCooldown(string $rule): bool
    {
        $minutes = max(1, (int) config('self_healing.cooldown_minutes', 15));

        return Cache::has(self::COOLDOWN_PREFIX.$rule);
    }

    private function setCooldown(string $rule): void
    {
        $minutes = max(1, (int) config('self_healing.cooldown_minutes', 15));
        try {
            Cache::put(self::COOLDOWN_PREFIX.$rule, true, now()->addMinutes($minutes));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function recordRepeat(string $rule): void
    {
        if (! config('self_healing.learning.enabled', true)) {
            return;
        }
        $hours = max(1, (int) config('self_healing.learning.repeat_window_hours', 24));
        $key = self::REPEAT_PREFIX.$rule;
        try {
            $count = (int) Cache::get($key, 0);
            Cache::put($key, $count + 1, now()->addHours($hours));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function maybeEscalateRepeats(string $rule): void
    {
        if (! config('self_healing.learning.enabled', true)) {
            return;
        }
        $key = self::REPEAT_PREFIX.$rule;
        $after = max(2, (int) config('self_healing.learning.escalate_after_repeats', 4));
        try {
            $count = (int) Cache::get($key, 0);
            if ($count >= $after) {
                ObservabilityService::evaluateAlert(
                    'self_healing_recurring',
                    'critical',
                    'Self-healing: نمط متكرر — '.$rule,
                    "القاعدة نُفّذت {$count} مرة في نافذة التعلم. يُراجع السبب الجذري يدوياً.",
                    ['rule' => $rule, 'repeat_count' => $count]
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
