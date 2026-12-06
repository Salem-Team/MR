<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserSession;
use App\Services\Security\AuthAuditLogger;
use App\Services\Security\EnterpriseSessionRevoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthSessionController extends Controller
{
    /**
     * List active API sessions (Sanctum) for the current user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentPatId = optional($user->currentAccessToken())->getKey();

        $sessions = UserSession::query()
            ->where('user_id', $user->id)
            ->whereNotNull('personal_access_token_id')
            ->orderByDesc('last_seen_at')
            ->limit(50)
            ->get([
                'id',
                'personal_access_token_id',
                'device_info',
                'ip_address',
                'user_agent',
                'last_seen_at',
                'expires_at',
                'created_at',
            ]);

        return response()->json([
            'sessions' => $sessions->map(static function (UserSession $s) use ($currentPatId) {
                return [
                    'id' => $s->id,
                    'personal_access_token_id' => $s->personal_access_token_id,
                    'device_info' => $s->device_info,
                    'ip_address' => $s->ip_address,
                    'user_agent' => $s->user_agent !== null && strlen((string) $s->user_agent) > 180
                        ? mb_substr((string) $s->user_agent, 0, 180).'…'
                        : $s->user_agent,
                    'last_seen_at' => $s->last_seen_at?->toIso8601String(),
                    'expires_at' => $s->expires_at?->toIso8601String(),
                    'created_at' => $s->created_at?->toIso8601String(),
                    'is_current' => $currentPatId !== null && (int) $s->personal_access_token_id === (int) $currentPatId,
                ];
            }),
            'current_personal_access_token_id' => $currentPatId,
        ]);
    }

    /**
     * Revoke a specific API session (deletes Sanctum token + refresh link + user_sessions row).
     */
    public function destroy(Request $request, UserSession $userSession): JsonResponse
    {
        $user = $request->user();
        if ((int) $userSession->user_id !== (int) $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $patId = (int) ($userSession->personal_access_token_id ?? 0);
        if ($patId <= 0) {
            return response()->json(['message' => 'Session not found.'], 404);
        }

        AuthAuditLogger::record(
            (int) $user->id,
            $patId,
            null,
            'session_revoked_remote',
            (string) $request->ip(),
            (string) ($request->userAgent() ?? ''),
            ['user_session_id' => $userSession->id]
        );

        app(EnterpriseSessionRevoker::class)->revokeSingleAccessToken($patId);

        $currentId = optional($user->currentAccessToken());
        $wasCurrent = $currentId instanceof PersonalAccessToken && (int) $currentId->getKey() === $patId;

        return response()->json([
            'success' => true,
            'message' => 'تم إنهاء الجلسة.',
            'revoked_current' => $wasCurrent,
        ]);
    }
}
