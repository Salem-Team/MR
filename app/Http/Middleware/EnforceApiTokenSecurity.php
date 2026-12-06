<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\Services\Security\Adaptive\AdaptiveSecurityOrchestrator;
use App\Services\Security\AuthAuditLogger;
use App\Services\Security\EnterpriseSessionRevoker;
use App\Services\UserSessionRegistry;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fingerprint (IP + UA), sliding access-token expiry, session last_seen (API bearer / cookie).
 */
class EnforceApiTokenSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $pat = $user->currentAccessToken();
        if (! $pat instanceof PersonalAccessToken) {
            return $next($request);
        }

        $patId = (int) $pat->getKey();
        $ip = (string) $request->ip();
        $ua = trim((string) ($request->userAgent() ?? ''));
        $tokenExpires = $pat->expires_at instanceof \DateTimeInterface ? $pat->expires_at : null;

        if (! UserSessionRegistry::tableReady()) {
            return $next($request);
        }

        $session = UserSession::query()->where('personal_access_token_id', $patId)->first();
        if ($session === null) {
            UserSessionRegistry::touchApiSession(
                (int) $user->getKey(),
                $patId,
                $ip !== '' ? $ip : null,
                $ua,
                null,
                $tokenExpires
            );

            return $next($request);
        }

        $block = $this->applyFingerprint($user, $pat, $session, $ip, $ua);
        if ($block instanceof Response) {
            return $block;
        }

        $adaptive = app(AdaptiveSecurityOrchestrator::class)->evaluateSampledApiRequest($request, $user, $pat, $session);
        if ($adaptive instanceof Response) {
            return $adaptive;
        }

        $this->applySlidingExpiration($pat);

        try {
            $session->forceFill(['last_seen_at' => now()])->save();
        } catch (\Throwable) {
        }

        return $next($request);
    }

    private function applyFingerprint(object $user, PersonalAccessToken $pat, UserSession $session, string $ip, string $ua): ?Response
    {
        $mode = (string) config('security.api_token_fingerprint_mode', 'off');
        if ($mode === 'off') {
            return null;
        }

        $checkIp = (bool) config('security.api_token_fingerprint_check_ip', true);
        $checkUa = (bool) config('security.api_token_fingerprint_check_ua', true);

        $storedIp = (string) ($session->ip_address ?? '');
        $storedUa = trim((string) ($session->user_agent ?? ''));

        $ipOk = ! $checkIp || ($storedIp === '' && $ip === '') || ($storedIp !== '' && hash_equals($storedIp, $ip));
        $uaOk = ! $checkUa || ($storedUa === '' && $ua === '') || ($storedUa !== '' && hash_equals(hash('sha256', $storedUa), hash('sha256', $ua)));

        if ($ipOk && $uaOk) {
            return null;
        }

        AuthAuditLogger::record((int) $user->getKey(), (int) $pat->getKey(), null, 'fingerprint_mismatch', $ip !== '' ? $ip : null, $ua, [
            'expected_ip' => $storedIp,
            'check_ip' => $checkIp,
            'check_ua' => $checkUa,
            'mode' => $mode,
        ]);

        if ($mode === 'log') {
            return null;
        }

        if ($mode === 'enforce') {
            app(EnterpriseSessionRevoker::class)->revokeSingleAccessToken((int) $pat->getKey());

            return response()->json([
                'message' => 'تم إنهاء الجلسة لأسباب أمنية (عدم تطابق الجهاز أو الشبكة). يرجى تسجيل الدخول مرة أخرى.',
                'code' => 'token_fingerprint_rejected',
            ], 401);
        }

        return null;
    }

    private function applySlidingExpiration(PersonalAccessToken $pat): void
    {
        if (! (bool) config('security.api_token_sliding_enabled', false)) {
            return;
        }

        $extend = max(1, (int) config('security.api_token_sliding_extend_minutes', 30));
        $maxMin = max(1, (int) config('security.api_token_absolute_max_minutes', 43200));

        $issued = $pat->created_at ?? now();
        $absoluteCap = $issued->copy()->addMinutes($maxMin);
        $candidate = now()->addMinutes($extend);
        $newExpiry = $candidate->lessThan($absoluteCap) ? $candidate : $absoluteCap;

        if ($pat->expires_at !== null && $newExpiry->greaterThan($pat->expires_at)) {
            $pat->expires_at = $newExpiry;
            $pat->save();
        }
    }
}
