<?php

namespace App\Services\Resilience;

use Illuminate\Database\QueryException;

/**
 * Controlled retry with exponential backoff for transient errors.
 * Max 2–3 attempts; short delays so request thread is not blocked excessively.
 */
final class RetryService
{
    private const DEFAULT_MAX_ATTEMPTS = 3;

    private const BASE_DELAY_MS = 50;

    private const MAX_DELAY_MS = 250;

    public function __construct(
        private int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS,
        private int $baseDelayMs = self::BASE_DELAY_MS,
        private int $maxDelayMs = self::MAX_DELAY_MS,
    ) {}

    /**
     * Run the operation with retries. Returns result or rethrows last exception.
     * Delay between attempts: baseDelay * 2^(attempt-1), capped at maxDelayMs.
     */
    public function attempt(callable $operation, ?callable $isRetryable = null): mixed
    {
        $attempt = 0;
        $last = null;
        $isRetryable = $isRetryable ?? fn (\Throwable $e) => $this->isTransient($e);

        while (true) {
            try {
                return $operation();
            } catch (\Throwable $e) {
                $last = $e;
                $attempt++;
                if ($attempt >= $this->maxAttempts || ! $isRetryable($e)) {
                    throw $e;
                }
                $delayMs = min($this->baseDelayMs * (1 << ($attempt - 1)), $this->maxDelayMs);
                usleep($delayMs * 1000);
            }
        }
    }

    private function isTransient(\Throwable $e): bool
    {
        $msg = $e->getMessage();
        if ($e instanceof \PDOException) {
            return str_contains($msg, '2002') || str_contains($msg, '2006') || str_contains($msg, 'connection');
        }
        if ($e instanceof QueryException) {
            return str_contains($msg, 'Connection') || str_contains($msg, 'timeout');
        }

        return false;
    }
}
