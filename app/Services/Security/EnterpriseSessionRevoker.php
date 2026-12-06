<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\User;
use App\Services\Api\ApiRefreshTokenService;
use App\Services\UserSessionRegistry;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Revokes all Sanctum tokens + refresh rows + user_sessions for a user (compromise / replay response).
 */
final class EnterpriseSessionRevoker
{
    public function revokeAllForUser(int $userId): void
    {
        $user = User::query()->find($userId);
        if ($user === null) {
            return;
        }

        DB::transaction(function () use ($user, $userId): void {
            $tokenIds = $user->tokens()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            UserSessionRegistry::deleteByAccessTokenIds($tokenIds);
            $user->tokens()->delete();

            if ((bool) config('security.api_refresh_tokens_enabled', false)) {
                app(ApiRefreshTokenService::class)->revokeForUser($userId);
            }
        }, 3);
    }

    public function revokeSingleAccessToken(int $personalAccessTokenId): void
    {
        DB::transaction(function () use ($personalAccessTokenId): void {
            UserSessionRegistry::deleteByAccessTokenId($personalAccessTokenId);
            PersonalAccessToken::query()->whereKey($personalAccessTokenId)->delete();
            if ((bool) config('security.api_refresh_tokens_enabled', false)) {
                app(ApiRefreshTokenService::class)->revokeByAccessTokenId($personalAccessTokenId);
            }
        }, 3);
    }
}
