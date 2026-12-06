<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Simple circuit breaker for external or fragile operations (Redis, HTTP, etc.).
 * Prevents cascading failure: after too many failures, calls fail fast until reset.
 */
class CircuitBreakerService
{
    protected string $keyPrefix = 'circuit_breaker:';

    public function __construct(
        protected string $name,
        protected int $failureThreshold = 5,
        protected int $successThreshold = 2,
        protected int $timeoutSeconds = 60,
    ) {}

    public function call(callable $operation): mixed
    {
        if ($this->isOpen()) {
            throw new \RuntimeException("Circuit breaker [{$this->name}] is open.");
        }
        try {
            $result = $operation();
            $this->recordSuccess();

            return $result;
        } catch (\Throwable $e) {
            $this->recordFailure();
            Log::warning('CircuitBreaker failure', [
                'name' => $this->name,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function isOpen(): bool
    {
        $key = $this->stateKey();
        $state = Cache::get($key, ['failures' => 0, 'state' => 'closed']);
        if ($state['state'] === 'open' && isset($state['opened_at'])) {
            if ((time() - $state['opened_at']) >= $this->timeoutSeconds) {
                $state['state'] = 'half_open';
                $state['successes'] = 0;
                Cache::put($key, $state, $this->timeoutSeconds);

                return false;
            }
        }

        return $state['state'] === 'open';
    }

    protected function recordSuccess(): void
    {
        $key = $this->stateKey();
        $state = Cache::get($key, ['failures' => 0, 'state' => 'closed']);
        if ($state['state'] === 'half_open') {
            $state['successes'] = ($state['successes'] ?? 0) + 1;
            if ($state['successes'] >= $this->successThreshold) {
                $state = ['failures' => 0, 'state' => 'closed'];
            }
            Cache::put($key, $state, $this->timeoutSeconds);
        }
    }

    protected function recordFailure(): void
    {
        $key = $this->stateKey();
        $state = Cache::get($key, ['failures' => 0, 'state' => 'closed']);
        $state['failures'] = ($state['failures'] ?? 0) + 1;
        if ($state['failures'] >= $this->failureThreshold) {
            $state['state'] = 'open';
            $state['opened_at'] = time();
        }
        Cache::put($key, $state, $this->timeoutSeconds);
    }

    protected function stateKey(): string
    {
        return $this->keyPrefix.$this->name;
    }

    /**
     * Reset the circuit (e.g. after recovery or admin action).
     */
    public function reset(): void
    {
        Cache::forget($this->stateKey());
    }
}
