<?php

namespace Tests\Feature;

use App\Models\ObservabilitySystemAlert;
use App\Services\Resilience\SelfHealingOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SelfHealingOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_orchestrator_no_ops_when_disabled(): void
    {
        config(['self_healing.enabled' => false]);

        $orchestrator = app(SelfHealingOrchestrator::class);
        $out = $orchestrator->run();

        $this->assertFalse($out['enabled']);
        $this->assertSame([], $out['actions_taken']);
    }

    public function test_high_error_rate_creates_observability_alert_when_enabled(): void
    {
        if (! Schema::hasTable('observability_system_alerts')) {
            $this->markTestSkipped('observability tables missing');
        }

        config([
            'self_healing.enabled' => true,
            'observability.enabled' => true,
            'observability.alerts_enabled' => true,
            'self_healing.rules.high_error_rate.enabled' => true,
            'self_healing.rules.high_error_rate.threshold' => 5,
            'self_healing.rules.high_error_rate.window_minutes' => 5,
            'self_healing.rules.high_error_rate.observability_alert' => true,
            'self_healing.rules.high_error_rate.queue_restart' => false,
            'self_healing.rules.queue_backlog.enabled' => false,
            'self_healing.rules.db_circuit_open.enabled' => false,
            'self_healing.rules.slow_route_spike.enabled' => false,
        ]);

        $bucket = now()->format('Y-m-d-H-i');
        Cache::put('observability:error_counts', [
            'buckets' => [
                $bucket => 10,
            ],
        ], 3600);

        $orchestrator = app(SelfHealingOrchestrator::class);
        $out = $orchestrator->run();

        $this->assertTrue($out['enabled']);
        $this->assertNotEmpty($out['actions_taken']);

        $this->assertTrue(
            ObservabilitySystemAlert::where('type', 'self_healing')->exists()
        );
    }
}
