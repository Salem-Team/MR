<?php

declare(strict_types=1);

namespace App\Services\Api;

use App\Models\ApiRefreshToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ApiRefreshTokenService
{
    public function hashPlain(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * Used refresh token presented again (replay) — row exists and is revoked.
     */
    public function findRevokedByPlain(string $plain): ?ApiRefreshToken
    {
        $hash = $this->hashPlain($plain);

        return ApiRefreshToken::query()
            ->where('token_hash', $hash)
            ->whereNotNull('revoked_at')
            ->first();
    }

    /**
     * @return array{plain: string, model: ApiRefreshToken}
     */
    public function createForAccessToken(User $user, int $personalAccessTokenId, Carbon $expiresAt): array
    {
        $plain = 'rtr_'.Str::random(64);
        $hash = $this->hashPlain($plain);

        $model = ApiRefreshToken::query()->create([
            'user_id' => $user->id,
            'personal_access_token_id' => $personalAccessTokenId,
            'token_hash' => $hash,
            'expires_at' => $expiresAt,
        ]);

        return ['plain' => $plain, 'model' => $model];
    }

    public function revokeForUser(int $userId): void
    {
        ApiRefreshToken::query()->where('user_id', $userId)->update(['revoked_at' => Carbon::now()]);
    }

    public function revokeByAccessTokenId(int $personalAccessTokenId): void
    {
        ApiRefreshToken::query()
            ->where('personal_access_token_id', $personalAccessTokenId)
            ->update(['revoked_at' => Carbon::now()]);
    }

    /**
     * @return array{user: User, refresh: ApiRefreshToken}|null
     */
    public function findValidByPlain(string $plain): ?array
    {
        $hash = $this->hashPlain($plain);
        $row = ApiRefreshToken::query()->where('token_hash', $hash)->first();
        if ($row === null || ! $row->isValid()) {
            return null;
        }

        $user = User::query()->find($row->user_id);
        if ($user === null || $user->status !== 'active') {
            return null;
        }

        $patId = (int) ($row->personal_access_token_id ?? 0);
        if ($patId > 0 && ! PersonalAccessToken::query()->whereKey($patId)->exists()) {
            $row->forceFill(['revoked_at' => Carbon::now()])->save();

            return null;
        }

        return ['user' => $user, 'refresh' => $row];
    }

    /**
     * Touch last_used_at, delete linked PAT, revoke refresh row (single-use rotation).
     */
    public function consumeForRotation(ApiRefreshToken $token): void
    {
        DB::transaction(function () use ($token): void {
            $token->forceFill(['last_used_at' => Carbon::now()])->save();
            $patId = (int) ($token->personal_access_token_id ?? 0);
            if ($patId > 0) {
                PersonalAccessToken::query()->whereKey($patId)->delete();
            }
            $token->forceFill(['revoked_at' => Carbon::now()])->save();
        }, 3);
    }
}
