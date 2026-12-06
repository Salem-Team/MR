<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

use App\Models\User;
use App\Models\UserSession;
use App\Services\Security\AuthAuditLogger;
use App\Services\Security\EnterpriseSessionRevoker;
use App\Services\Security\SecurityAlertDispatcher;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adaptive risk evaluation: login hook + sampled API requests.
 */
final class AdaptiveSecurityOrchestrator
{
    public function __construct(
        private readonly IpGeoLookupService $geo,
        private readonly ImpossibleTravelDetector $travel,
        private readonly TokenRequestRateTracker $rateTracker,
        private readonly RiskScoringEngine $engine,
        private readonly UserSecurityProfileService $profiles,
    ) {}

    /**
     * Run after successful JSON login, before/after profile update — uses previous profile row for travel.
     *
     * @return array{assessment: RiskAssessment, profile_before: \App\Models\UserSecurityProfile|null}
     */
    public function evaluateLoginContext(User $user, Request $request, int $personalAccessTokenId): array
    {
        if (! (bool) config('security_adaptive.enabled', false)) {
            $empty = new RiskAssessment(0, RiskBand::Low, []);

            return ['assessment' => $empty, 'profile_before' => $this->profiles->getProfile((int) $user->id)];
        }

        $profileBefore = $this->profiles->getProfile((int) $user->id);
        $ip = (string) $request->ip();
        $ua = trim((string) ($request->userAgent() ?? ''));
        $currentGeo = $this->geo->lookup($ip);

        $signals = $this->buildSignalsFromLogin($profileBefore, $ip, $ua, $currentGeo);

        $assessment = $this->engine->score($signals);

        AuthAuditLogger::record(
            (int) $user->id,
            $personalAccessTokenId,
            null,
            'adaptive_login_risk',
            $ip !== '' ? $ip : null,
            $ua,
            ['sample' => 'login', 'signals' => $signals],
            $assessment->band->value,
            $assessment->score,
            $signals
        );

        SecurityAlertDispatcher::dispatchIfConfigured($user, $assessment, 'login');

        return ['assessment' => $assessment, 'profile_before' => $profileBefore];
    }

    /**
     * Sampled API risk — returns 401 Response if session must be killed.
     */
    public function evaluateSampledApiRequest(
        Request $request,
        User $user,
        PersonalAccessToken $pat,
        UserSession $session,
    ): ?Response {
        if (! (bool) config('security_adaptive.enabled', false)) {
            return null;
        }

        $pct = (int) config('security_adaptive.risk_sample_percent', 0);
        if ($pct <= 0) {
            return null;
        }

        $patId = (int) $pat->getKey();
        $h = crc32((string) $patId.'|'.$request->path().'|'.(string) floor(time() / 10));
        if (($h % 100) >= $pct) {
            return null;
        }

        $ip = (string) $request->ip();
        $ua = trim((string) ($request->userAgent() ?? ''));
        $storedIp = (string) ($session->ip_address ?? '');
        $storedUa = trim((string) ($session->user_agent ?? ''));

        $signals = [
            'ip_changed' => $storedIp !== '' && $ip !== '' && ! hash_equals($storedIp, $ip),
            'ua_changed' => $storedUa !== '' && $ua !== '' && ! hash_equals(hash('sha256', $storedUa), hash('sha256', $ua)),
            'country_changed' => false,
            'impossible_travel' => false,
            'request_rate_abuse' => false,
            'refresh_replay' => false,
        ];

        $profile = $this->profiles->getProfile((int) $user->id);
        $currentGeo = $this->geo->lookup($ip);

        if ($profile !== null && $currentGeo !== null && $profile->last_login_country && ($currentGeo['country'] ?? null)) {
            $signals['country_changed'] = ! hash_equals(
                (string) $profile->last_login_country,
                (string) $currentGeo['country']
            );
        }

        if ($profile !== null && $currentGeo !== null && $profile->last_lat !== null && $profile->last_lng !== null
            && $currentGeo['lat'] !== null && $currentGeo['lng'] !== null && $profile->last_login_at !== null) {
            $travelInfo = $this->travel->evaluate(
                ['lat' => (float) $profile->last_lat, 'lng' => (float) $profile->last_lng],
                ['lat' => (float) $currentGeo['lat'], 'lng' => (float) $currentGeo['lng']],
                $profile->last_login_at,
                now()
            );
            $signals['impossible_travel'] = $travelInfo['flagged'];
        }

        $rate = $this->rateTracker->incrementAndCheckAbuse($patId);
        $signals['request_rate_abuse'] = $rate['abuse'];

        $assessment = $this->engine->score($signals);

        if ($assessment->band === RiskBand::Medium && (bool) config('security_adaptive.auto_response_on_medium', true)) {
            AuthAuditLogger::record(
                (int) $user->id,
                $patId,
                null,
                'adaptive_api_risk_medium',
                $ip !== '' ? $ip : null,
                $ua,
                ['path' => $request->path(), 'rate' => $rate],
                $assessment->band->value,
                $assessment->score,
                $signals
            );
            SecurityAlertDispatcher::dispatchIfConfigured($user, $assessment, 'api_sample');

            return null;
        }

        if ($assessment->band !== RiskBand::High) {
            return null;
        }

        AuthAuditLogger::record(
            (int) $user->id,
            $patId,
            null,
            'adaptive_api_risk_high',
            $ip !== '' ? $ip : null,
            $ua,
            ['path' => $request->path(), 'rate' => $rate],
            $assessment->band->value,
            $assessment->score,
            $signals
        );

        SecurityAlertDispatcher::dispatchIfConfigured($user, $assessment, 'api_high');

        if ((bool) config('security_adaptive.auto_revoke_token_on_high', true)) {
            if ((bool) config('security_adaptive.auto_revoke_all_sessions_on_high', false)) {
                app(EnterpriseSessionRevoker::class)->revokeAllForUser((int) $user->id);
            } else {
                app(EnterpriseSessionRevoker::class)->revokeSingleAccessToken($patId);
            }

            return response()->json([
                'message' => 'تم إنهاء الجلسة بناءً على تقييم المخاطر. يرجى تسجيل الدخول مرة أخرى.',
                'code' => 'adaptive_risk_high',
            ], 401);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $currentGeo
     * @return array<string, bool>
     */
    private function buildSignalsFromLogin(?\App\Models\UserSecurityProfile $profileBefore, string $ip, string $ua, ?array $currentGeo): array
    {
        $signals = [
            'ip_changed' => false,
            'country_changed' => false,
            'ua_changed' => false,
            'request_rate_abuse' => false,
            'refresh_replay' => false,
            'impossible_travel' => false,
        ];

        if ($profileBefore === null) {
            return $signals;
        }

        $uaH = $ua !== '' ? hash('sha256', $ua) : null;
        if ($uaH !== null && $profileBefore->last_user_agent_hash !== null
            && ! hash_equals((string) $profileBefore->last_user_agent_hash, $uaH)) {
            $signals['ua_changed'] = true;
        }

        if ($profileBefore->last_login_ip !== null && $ip !== '' && ! hash_equals((string) $profileBefore->last_login_ip, $ip)) {
            $signals['ip_changed'] = true;
        }

        if ($currentGeo !== null && $profileBefore->last_login_country && ($currentGeo['country'] ?? null)) {
            $signals['country_changed'] = ! hash_equals(
                (string) $profileBefore->last_login_country,
                (string) $currentGeo['country']
            );
        }

        if ($profileBefore->last_lat !== null && $profileBefore->last_lng !== null
            && $currentGeo !== null && $currentGeo['lat'] !== null && $currentGeo['lng'] !== null
            && $profileBefore->last_login_at !== null) {
            $t = $this->travel->evaluate(
                ['lat' => (float) $profileBefore->last_lat, 'lng' => (float) $profileBefore->last_lng],
                ['lat' => (float) $currentGeo['lat'], 'lng' => (float) $currentGeo['lng']],
                $profileBefore->last_login_at,
                now()
            );
            $signals['impossible_travel'] = $t['flagged'];
        }

        return $signals;
    }
}
