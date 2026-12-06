<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Idempotency for create/update requests: same key => same response, no duplicate side effects.
 * Use header X-Idempotency-Key or body idempotency_key (for form submissions).
 * TTL 24h; key scoped per user when authenticated.
 */
final class IdempotencyService
{
    private const PREFIX = 'idempotency:';

    private const TTL_SECONDS = 86400; // 24h

    /** Reject huge headers / body keys (DoS on cache key length). */
    private const MAX_RAW_KEY_BYTES = 512;

    public static function key(Request $request): ?string
    {
        $key = $request->header('X-Idempotency-Key')
            ?? $request->input('idempotency_key');

        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);
        if ($key === '' || strlen($key) > self::MAX_RAW_KEY_BYTES) {
            return null;
        }

        // Stable fingerprint: avoids Str::slug() collapsing distinct keys (UUID/base64/Unicode).
        $fingerprint = hash('sha256', $key);
        $userId = $request->user()?->id ?? $request->ip();

        return self::PREFIX.$userId.':'.$fingerprint;
    }

    /**
     * If a response was already stored for this idempotency key, return it (and mark as replayed).
     * Otherwise return null so the controller runs and then caller must call storeResponse().
     */
    public static function getStoredResponse(string $cacheKey): ?array
    {
        $payload = Cache::get($cacheKey);
        if (! is_array($payload)) {
            return null;
        }

        return $payload;
    }

    /**
     * Store successful response for replay on duplicate request.
     *
     * @param  array{status: int, headers: array, body: string}  $responseData
     */
    public static function storeResponse(string $cacheKey, array $responseData): void
    {
        Cache::put($cacheKey, $responseData, self::TTL_SECONDS);
    }

    /**
     * Acquire lock so only one request with this key proceeds; others wait and then get stored response.
     * Returns lock instance; caller must release in finally.
     */
    public static function acquireLock(string $cacheKey, int $seconds = 15)
    {
        return Cache::lock($cacheKey.':lock', $seconds);
    }
}
