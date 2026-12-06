<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

use App\Models\User;
use App\Models\UserSecurityProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class UserSecurityProfileService
{
    public function __construct(
        private readonly IpGeoLookupService $geo,
    ) {}

    public function tableReady(): bool
    {
        try {
            return Schema::hasTable('user_security_profiles');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Persist last known good location after successful API login (for future travel checks).
     */
    public function recordSuccessfulLogin(User $user, Request $request): void
    {
        if (! $this->tableReady() || ! (bool) config('security_adaptive.enabled', false)) {
            return;
        }

        $ip = (string) $request->ip();
        $geo = $this->geo->lookup($ip) ?? ['country' => null, 'lat' => null, 'lng' => null];
        $ua = trim((string) ($request->userAgent() ?? ''));
        $uaHash = $ua !== '' ? hash('sha256', $ua) : null;

        UserSecurityProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'last_login_ip' => $ip !== '' ? mb_substr($ip, 0, 45) : null,
                'last_login_country' => $geo['country'] ?? null,
                'last_user_agent_hash' => $uaHash,
                'last_lat' => $geo['lat'] ?? null,
                'last_lng' => $geo['lng'] ?? null,
                'last_login_at' => now(),
            ]
        );
    }

    public function getProfile(int $userId): ?UserSecurityProfile
    {
        if (! $this->tableReady()) {
            return null;
        }

        return UserSecurityProfile::query()->where('user_id', $userId)->first();
    }
}
