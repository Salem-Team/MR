<?php

namespace App\Services\Resilience;

/**
 * File-based circuit breaker for database access.
 * State is stored in storage/app/resilience/ so it works when DB and Redis are down.
 * Prevents cascading failures: after repeated DB failures, stop attempting for a short period.
 */
final class DatabaseCircuitBreaker
{
    private const DEFAULT_FAILURE_THRESHOLD = 5;

    private const DEFAULT_SUCCESS_THRESHOLD = 2;

    private const DEFAULT_OPEN_SECONDS = 30;

    private const STATE_FILE = 'resilience/db_circuit_state.json';

    public function __construct(
        private int $failureThreshold = self::DEFAULT_FAILURE_THRESHOLD,
        private int $successThreshold = self::DEFAULT_SUCCESS_THRESHOLD,
        private int $openSeconds = self::DEFAULT_OPEN_SECONDS,
    ) {}

    public function isOpen(): bool
    {
        $state = $this->readState();
        if ($state['state'] !== 'open') {
            return false;
        }
        $openedAt = $state['opened_at'] ?? 0;
        if ((time() - $openedAt) >= $this->openSeconds) {
            $this->writeState(['state' => 'half_open', 'successes' => 0, 'failures' => 0]);

            return false;
        }

        return true;
    }

    public function recordSuccess(): void
    {
        $state = $this->readState();
        if ($state['state'] === 'half_open') {
            $successes = (($state['successes'] ?? 0) + 1);
            if ($successes >= $this->successThreshold) {
                $this->writeState(['state' => 'closed', 'failures' => 0, 'successes' => 0]);

                return;
            }
            $state['successes'] = $successes;
            $this->writeState($state);
        } elseif ($state['state'] === 'closed') {
            $this->writeState(['state' => 'closed', 'failures' => 0, 'successes' => 0]);
        }
    }

    public function recordFailure(): void
    {
        $state = $this->readState();
        $failures = (($state['failures'] ?? 0) + 1);
        if ($failures >= $this->failureThreshold) {
            $this->writeState([
                'state' => 'open',
                'failures' => $failures,
                'opened_at' => time(),
            ]);

            return;
        }
        $state['failures'] = $failures;
        $state['state'] = $state['state'] ?? 'closed';
        $this->writeState($state);
    }

    public function reset(): void
    {
        $this->writeState(['state' => 'closed', 'failures' => 0, 'successes' => 0]);
    }

    public function status(): array
    {
        $state = $this->readState();

        return [
            'state' => $state['state'] ?? 'closed',
            'failures' => $state['failures'] ?? 0,
            'opened_at' => $state['opened_at'] ?? null,
        ];
    }

    private function readState(): array
    {
        $path = $this->statePath();
        try {
            if (! is_file($path)) {
                return ['state' => 'closed', 'failures' => 0];
            }
            $raw = @file_get_contents($path);
            if ($raw === false) {
                return ['state' => 'closed', 'failures' => 0];
            }
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : ['state' => 'closed', 'failures' => 0];
        } catch (\Throwable $e) {
            return ['state' => 'closed', 'failures' => 0];
        }
    }

    private function writeState(array $state): void
    {
        $dir = dirname($this->statePath());
        try {
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (is_dir($dir)) {
                @file_put_contents($this->statePath(), json_encode($state), LOCK_EX);
            }
        } catch (\Throwable $e) {
            // Do not throw — circuit breaker must not break the app
        }
    }

    private function statePath(): string
    {
        return storage_path('app/'.self::STATE_FILE);
    }
}
