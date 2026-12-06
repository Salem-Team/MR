<?php

namespace App\Services;

use App\Models\UserSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Tracks distinct web/API sessions per user without mutating the users row (avoids global cache invalidation storms).
 */
final class UserSessionRegistry
{
    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('user_sessions');
        } catch (Throwable) {
            return false;
        }
    }

    public static function touchWebSession(
        int $userId,
        string $laravelSessionId,
        ?string $ip,
        string $userAgent,
        ?string $deviceInfo = null,
    ): void {
        if (! self::tableReady() || $laravelSessionId === '') {
            return;
        }

        $expiresAt = now()->addMinutes((int) config('session.lifetime', 120));

        try {
            // Transaction + retries: concurrent logins from many devices can contend on user_sessions (unique keys).
            DB::transaction(function () use ($userId, $laravelSessionId, $ip, $userAgent, $deviceInfo, $expiresAt) {
                UserSession::query()->updateOrCreate(
                    ['laravel_session_id' => $laravelSessionId],
                    [
                        'user_id' => $userId,
                        'personal_access_token_id' => null,
                        'device_info' => $deviceInfo ?? UserSecurityActivityService::deviceLabelFromUserAgent($userAgent),
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                        'expires_at' => $expiresAt,
                        'last_seen_at' => now(),
                    ]
                );
            }, 3);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function touchApiSession(
        int $userId,
        int $personalAccessTokenId,
        ?string $ip,
        string $userAgent,
        ?string $deviceInfo = null,
        ?\DateTimeInterface $tokenExpiresAt = null,
    ): void {
        if (! self::tableReady()) {
            return;
        }

        $expiresAt = $tokenExpiresAt;
        if ($expiresAt === null) {
            $minutes = config('sanctum.expiration');
            if ($minutes !== null && (int) $minutes > 0) {
                $expiresAt = now()->addMinutes((int) $minutes);
            }
        }

        try {
            DB::transaction(function () use ($userId, $personalAccessTokenId, $ip, $userAgent, $deviceInfo, $expiresAt) {
                if (! PersonalAccessToken::query()->whereKey($personalAccessTokenId)->exists()) {
                    return;
                }

                UserSession::query()->updateOrCreate(
                    ['personal_access_token_id' => $personalAccessTokenId],
                    [
                        'user_id' => $userId,
                        'laravel_session_id' => null,
                        'device_info' => $deviceInfo ?? UserSecurityActivityService::deviceLabelFromUserAgent($userAgent),
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                        'expires_at' => $expiresAt,
                        'last_seen_at' => now(),
                    ]
                );
            }, 3);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function deleteByLaravelSessionId(?string $laravelSessionId): void
    {
        if (! self::tableReady() || $laravelSessionId === null || $laravelSessionId === '') {
            return;
        }

        try {
            UserSession::query()->where('laravel_session_id', $laravelSessionId)->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function deleteByAccessTokenId(?int $personalAccessTokenId): void
    {
        if (! self::tableReady() || $personalAccessTokenId === null || $personalAccessTokenId <= 0) {
            return;
        }

        try {
            UserSession::query()->where('personal_access_token_id', $personalAccessTokenId)->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  list<int>  $personalAccessTokenIds
     */
    public static function deleteByAccessTokenIds(array $personalAccessTokenIds): void
    {
        if (! self::tableReady()) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $personalAccessTokenIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }

        try {
            UserSession::query()->whereIn('personal_access_token_id', $ids)->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function pruneExpired(): void
    {
        if (! self::tableReady()) {
            return;
        }
        try {
            UserSession::query()->whereNotNull('expires_at')->where('expires_at', '<', now())->delete();
        } catch (Throwable) {
            // ignore
        }
    }
}
