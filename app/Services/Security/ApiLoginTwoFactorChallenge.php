<?php

declare(strict_types=1);

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Temporary state between password verification and OTP for JSON API login.
 */
final class ApiLoginTwoFactorChallenge
{
    private const PREFIX = 'api_login_2fa:';

    private const TTL_SECONDS = 300;

    public static function create(int $userId): string
    {
        $token = Str::random(64);
        Cache::put(self::PREFIX.$token, ['user_id' => $userId], now()->addSeconds(self::TTL_SECONDS));

        return $token;
    }

    /**
     * Read user id without consuming the challenge (wrong OTP must not invalidate the step).
     */
    public static function peekUserId(string $token): ?int
    {
        $key = self::PREFIX.$token;
        $payload = Cache::get($key);
        if (! is_array($payload) || ! isset($payload['user_id'])) {
            return null;
        }

        return (int) $payload['user_id'];
    }

    public static function forget(string $token): void
    {
        Cache::forget(self::PREFIX.$token);
    }
}
