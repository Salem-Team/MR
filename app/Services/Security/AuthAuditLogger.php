<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\AuthAuditLog;
use Illuminate\Support\Facades\Schema;

final class AuthAuditLogger
{
    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('auth_audit_logs');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>|null  $riskSignals
     */
    public static function record(
        ?int $userId,
        ?int $personalAccessTokenId,
        ?int $apiRefreshTokenId,
        string $action,
        ?string $ip,
        ?string $userAgent,
        ?array $metadata = null,
        ?string $riskLevel = null,
        ?int $riskScore = null,
        ?array $riskSignals = null,
    ): void {
        if (! self::tableReady()) {
            return;
        }

        $ua = $userAgent !== null && $userAgent !== '' ? mb_substr($userAgent, 0, 512) : null;

        $row = [
            'user_id' => $userId,
            'personal_access_token_id' => $personalAccessTokenId,
            'api_refresh_token_id' => $apiRefreshTokenId,
            'action' => mb_substr($action, 0, 64),
            'ip_address' => $ip !== null && $ip !== '' ? mb_substr($ip, 0, 45) : null,
            'user_agent_hash' => $ua !== null ? hash('sha256', $ua) : null,
            'user_agent_excerpt' => $ua,
            'metadata' => $metadata,
            'created_at' => now(),
        ];

        if (Schema::hasColumn('auth_audit_logs', 'risk_level')) {
            $row['risk_level'] = $riskLevel !== null ? mb_substr($riskLevel, 0, 16) : null;
            $row['risk_score'] = $riskScore;
            $row['risk_signals'] = $riskSignals;
        }

        try {
            AuthAuditLog::query()->create($row);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
