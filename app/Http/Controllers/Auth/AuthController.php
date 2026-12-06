<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvite;
use App\Services\Api\ApiRefreshTokenService;
use App\Services\Security\Adaptive\RiskScoringEngine;
use App\Services\Security\ApiLoginTwoFactorChallenge;
use App\Services\Security\AuthAuditLogger;
use App\Services\Security\EnterpriseSessionRevoker;
use App\Services\Security\LoginAttemptGuard;
use App\Services\Security\SecurityAlertDispatcher;
use App\Services\UserSessionRegistry;
use App\Support\PasswordRules;
use App\Support\Security;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));

        $validator = validator_merged(
            [
                'email' => $email,
                'password' => $request->input('password'),
            ],
            [
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', 'min:1', 'max:255'],
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $ipKey = 'login.ip.'.$request->ip();
        $emailKey = 'login.email.'.$email;

        /** @var LoginAttemptGuard $lockout */
        $lockout = app(LoginAttemptGuard::class);

        try {
            $lockout->assertNotLocked($email);
        } catch (ValidationException $e) {
            return response()->json([
                'errors' => $e->errors(),
            ], 429);
        }

        if (Security::forceApiLoginRateLimit()) {
            if (RateLimiter::tooManyAttempts($ipKey, 5)) {
                $seconds = RateLimiter::availableIn($ipKey);

                return response()->json([
                    'errors' => [
                        'email' => ['تم تجاوز عدد المحاولات المسموح بها. يرجى المحاولة مرة أخرى بعد '.$seconds.' ثانية.'],
                    ],
                ], 429);
            }

            if (RateLimiter::tooManyAttempts($emailKey, 10)) {
                $seconds = RateLimiter::availableIn($emailKey);

                return response()->json([
                    'errors' => [
                        'email' => ['تم تجاوز عدد المحاولات المسموح بها. يرجى المحاولة مرة أخرى بعد '.$seconds.' ثانية.'],
                    ],
                ], 429);
            }
        }

        // Prefer indexed `email = ?` (matches Fortify normalization); LOWER(email) cannot use the unique index on MySQL.
        $user = User::query()->where('email', $email)->first();
        if (! $user instanceof User && $email !== '') {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        }

        $dummyHash = (string) config(
            'hashing.dummy_verify_hash',
            '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
        );
        $passwordValid = Hash::check((string) $request->input('password'), $user?->password ?? $dummyHash);

        if (! $user instanceof User || ! $passwordValid) {
            RateLimiter::hit($ipKey, 900);
            RateLimiter::hit($emailKey, 600);
            $lockout->recordFailure($email, $request->ip());
            Log::warning('Login failed: invalid credentials', [
                'email' => $email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'errors' => [
                    'email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة'],
                ],
            ], 400);
        }

        // Same status code/message family as credential failure to reduce account-state oracle (OWASP).
        if ($user->status !== 'active') {
            RateLimiter::hit($ipKey, 900);
            Log::warning('Login blocked: inactive account', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'errors' => [
                    'email' => ['تعذّر تسجيل الدخول. يرجى الاتصال بالدعم.'],
                ],
            ], 400);
        }

        // Password verified — clear progressive lockout before optional 2FA step.
        $lockout->clear($email);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $challenge = ApiLoginTwoFactorChallenge::create((int) $user->id);

            return response()->json([
                'two_factor_required' => true,
                'login_challenge' => $challenge,
            ], 200);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($emailKey);
        $user->updateLastActivity();

        return $this->issueAuthenticatedJsonResponse($request, $user, 201);
    }

    /**
     * Exchange a refresh token for a new access token (+ optional new refresh when enabled).
     */
    public function refresh(Request $request): JsonResponse
    {
        $validator = validator_merged(
            $request->all(),
            [
                'refresh_token' => ['required', 'string', 'min:20', 'max:512'],
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        if (! (bool) config('security.api_refresh_tokens_enabled', false)) {
            return response()->json([
                'message' => 'Refresh tokens are not enabled on this server.',
            ], 503);
        }

        /** @var ApiRefreshTokenService $refreshSvc */
        $refreshSvc = app(ApiRefreshTokenService::class);
        $plain = (string) $request->input('refresh_token');

        $revokedHit = $refreshSvc->findRevokedByPlain($plain);
        if ($revokedHit !== null && (bool) config('security.api_anomaly_refresh_replay_revoke_all', true)) {
            $replayRisk = null;
            if ((bool) config('security_adaptive.enabled', false)) {
                $replayRisk = app(RiskScoringEngine::class)->score(['refresh_replay' => true]);
            }

            AuthAuditLogger::record(
                (int) $revokedHit->user_id,
                null,
                (int) $revokedHit->getKey(),
                'refresh_token_replay',
                (string) $request->ip(),
                (string) ($request->userAgent() ?? ''),
                ['suspicious' => true],
                $replayRisk?->band->value,
                $replayRisk?->score,
                $replayRisk?->signals
            );

            $replayUser = User::query()->find((int) $revokedHit->user_id);
            if ($replayRisk !== null && $replayUser !== null) {
                SecurityAlertDispatcher::dispatchIfConfigured($replayUser, $replayRisk, 'refresh_token_replay');
            }

            app(EnterpriseSessionRevoker::class)->revokeAllForUser((int) $revokedHit->user_id);

            return response()->json([
                'message' => 'Refresh token reuse detected. All sessions have been revoked for security.',
                'code' => 'refresh_token_replay',
            ], 401);
        }

        $found = $refreshSvc->findValidByPlain($plain);
        if ($found === null) {
            return response()->json([
                'message' => 'Invalid or expired refresh token.',
            ], 401);
        }

        $refreshSvc->consumeForRotation($found['refresh']);

        return $this->issueAuthenticatedJsonResponse($request, $found['user']->fresh(), 200);
    }

    public function twoFactorChallenge(Request $request): JsonResponse
    {
        $validator = validator_merged(
            $request->all(),
            [
                'login_challenge' => ['required', 'string', 'size:64'],
                'code' => ['nullable', 'string', 'max:32'],
                'recovery_code' => ['nullable', 'string', 'max:64'],
            ]
        );

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->toArray()], 422);
        }

        if (! $request->filled('code') && ! $request->filled('recovery_code')) {
            return response()->json([
                'errors' => ['code' => ['رمز التحقق أو رمز الاسترداد مطلوب.']],
            ], 422);
        }

        if (Security::forceApiLoginRateLimit()) {
            $otpKey = '2fa.otp.ip.'.$request->ip();
            if (RateLimiter::tooManyAttempts($otpKey, 25)) {
                $seconds = RateLimiter::availableIn($otpKey);

                return response()->json([
                    'message' => 'تم تجاوز عدد محاولات التحقق. يرجى المحاولة بعد '.$seconds.' ثانية.',
                ], 429);
            }
        }

        $userId = ApiLoginTwoFactorChallenge::peekUserId((string) $request->input('login_challenge'));
        if ($userId === null || $userId <= 0) {
            return response()->json(['message' => 'انتهت صلاحية خطوة التحقق. أعد تسجيل الدخول.'], 422);
        }

        $user = User::query()->find($userId);
        if (! $user || ! $user->hasEnabledTwoFactorAuthentication()) {
            return response()->json(['message' => 'طلب غير صالح.'], 422);
        }

        $verified = false;
        if ($request->filled('code')) {
            $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);
            $verified = app(TwoFactorAuthenticationProvider::class)->verify($secret, (string) $request->input('code'));
        } elseif ($request->filled('recovery_code')) {
            $provided = (string) $request->input('recovery_code');
            $match = collect($user->recoveryCodes())->first(function ($code) use ($provided) {
                return is_string($code) && hash_equals($code, $provided);
            });
            if ($match !== null) {
                $user->replaceRecoveryCode($match);
                $verified = true;
            }
        }

        if (! $verified) {
            if (Security::forceApiLoginRateLimit()) {
                RateLimiter::hit('2fa.otp.ip.'.$request->ip(), 900);
            }
            Log::warning('API 2FA challenge failed', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return response()->json(['message' => 'رمز التحقق غير صحيح.'], 422);
        }

        if (Security::forceApiLoginRateLimit()) {
            RateLimiter::clear('2fa.otp.ip.'.$request->ip());
        }

        ApiLoginTwoFactorChallenge::forget((string) $request->input('login_challenge'));

        $user->updateLastActivity();

        return $this->issueAuthenticatedJsonResponse($request, $user, 201);
    }

    public function register(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));

        $rules = [
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => array_merge(PasswordRules::required(), ['max:255']),
        ];

        if (! config('security.allow_public_registration', false)) {
            $rules['invite_token'] = ['required', 'string', 'min:32', 'max:128'];
        } else {
            $rules['invite_token'] = ['nullable', 'string', 'max:128'];
        }

        $validator = validator_merged(
            [
                'username' => $request->input('username'),
                'email' => $email,
                'password' => $request->input('password'),
                'invite_token' => $request->input('invite_token'),
            ],
            $rules
        );

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $user = null;
        DB::transaction(function () use ($request, $email, &$user): void {
            $tenantId = null;
            if (! Security::allowsPublicApiRegistration()) {
                $invite = UserInvite::findValidByPlainToken((string) $request->input('invite_token'));
                if ($invite === null) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'invite_token' => ['دعوة غير صالحة أو منتهية.'],
                    ]);
                }
                if ($invite->email !== null && $invite->email !== '' && $invite->email !== $email) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'email' => ['البريد الإلكتروني لا يطابق الدعوة.'],
                    ]);
                }
                $tenantId = $invite->tenant_id;
                $invite->markUsed();
            }

            $user = User::createTrusted([
                'name' => (string) $request->input('username'),
                'email' => $email,
                'password' => Hash::make((string) $request->input('password')),
                'role' => 'client',
                'status' => 'active',
                'tenant_id' => $tenantId,
            ]);

            $clientRole = Role::query()->where('slug', 'client')->first();
            if ($clientRole) {
                $user->syncRoles([$clientRole->id]);
            }
        });

        return $this->issueAuthenticatedJsonResponse($request, $user, 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $access = $request->user()->currentAccessToken();
        $accessId = $access !== null ? (int) ($access->getKey() ?? 0) : 0;

        if ($accessId > 0) {
            AuthAuditLogger::record(
                (int) $request->user()->id,
                $accessId,
                null,
                'logout',
                (string) $request->ip(),
                (string) ($request->userAgent() ?? ''),
                null
            );
            DB::transaction(function () use ($accessId): void {
                PersonalAccessToken::query()->whereKey($accessId)->delete();
                UserSessionRegistry::deleteByAccessTokenId($accessId);
                if ((bool) config('security.api_refresh_tokens_enabled', false)) {
                    app(ApiRefreshTokenService::class)->revokeByAccessTokenId($accessId);
                }
            }, 3);
        }

        $response = response()->json([
            'success' => true,
            'message' => 'تم تسجيل الخروج بنجاح',
        ], 200);

        return $this->withoutApiTokenCookie($request, $response);
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'userData' => [
                'id' => $user->id,
                'fullName' => $user->name,
                'username' => $user->email,
                'avatar' => $user->profile_picture ?? '/images/avatars/avatar-1.png',
                'email' => $user->email,
                'role' => $user->role,
            ],
            'userAbilityRules' => $this->getUserAbilityRules($user),
        ], 200);
    }

    private function issueAuthenticatedJsonResponse(Request $request, User $user, int $status): JsonResponse
    {
        $refreshEnabled = (bool) config('security.api_refresh_tokens_enabled', false);
        $expirationMinutes = $refreshEnabled
            ? max(1, (int) config('sanctum.access_token_ttl_minutes', 60))
            : max(1, (int) config('sanctum.expiration', 10080));
        $expiresAt = Carbon::now()->addMinutes($expirationMinutes);
        $abilities = $this->sanctumAbilitiesForUser($user);
        $newAccessToken = $user->createToken('auth-token', $abilities, $expiresAt);
        $pat = $newAccessToken->accessToken;
        $plain = $newAccessToken->plainTextToken;

        UserSessionRegistry::touchApiSession(
            $user->id,
            (int) $pat->getKey(),
            $request->ip(),
            (string) ($request->userAgent() ?? ''),
            null,
            $pat->expires_at
        );

        $user->pruneExcessPersonalAccessTokensIfConfigured();

        $plainRefresh = null;
        $refreshExpiresAt = null;
        $refreshModelId = null;
        if ($refreshEnabled) {
            $refreshTtl = max(1, (int) config('security.api_refresh_token_ttl_minutes', 43200));
            $refreshExpiresAt = Carbon::now()->addMinutes($refreshTtl);
            $pair = app(ApiRefreshTokenService::class)->createForAccessToken(
                $user,
                (int) $pat->getKey(),
                $refreshExpiresAt
            );
            $plainRefresh = $pair['plain'];
            $refreshModelId = (int) $pair['model']->getKey();
        }

        AuthAuditLogger::record(
            (int) $user->id,
            (int) $pat->getKey(),
            $refreshModelId,
            'login_success',
            (string) $request->ip(),
            (string) ($request->userAgent() ?? ''),
            [
                'api_path' => $request->path(),
                'refresh_enabled' => $refreshEnabled,
            ]
        );

        $payload = [
            'userData' => [
                'id' => $user->id,
                'fullName' => $user->name,
                'username' => $user->email,
                'avatar' => $user->profile_picture ?? '/images/avatars/avatar-1.png',
                'email' => $user->email,
                'role' => $user->role,
            ],
            'userAbilityRules' => $this->getUserAbilityRules($user),
        ];

        if ($this->shouldIncludeAccessTokenInJson($request)) {
            $payload['accessToken'] = $plain;
            if ($plainRefresh !== null) {
                $payload['refreshToken'] = $plainRefresh;
                $payload['expires_in'] = $expirationMinutes * 60;
                $payload['token_type'] = 'Bearer';
            }
        }

        $response = response()->json($payload, $status);

        if (config('security.api_token_http_only', true)) {
            $response = $this->withApiTokenCookie($request, $response, $plain, $expirationMinutes);
        }

        if ((bool) config('security_adaptive.enabled', false)) {
            try {
                app(\App\Services\Security\Adaptive\AdaptiveSecurityOrchestrator::class)
                    ->evaluateLoginContext($user, $request, (int) $pat->getKey());
                app(\App\Services\Security\Adaptive\UserSecurityProfileService::class)
                    ->recordSuccessfulLogin($user, $request);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $response;
    }

    /**
     * Sanctum abilities: wildcard for auth middleware plus explicit RBAC slugs for auditing / future ability checks.
     *
     * @return list<string>
     */
    private function sanctumAbilitiesForUser(User $user): array
    {
        try {
            $slugs = $user->getPermissionSlugs();
        } catch (\Throwable) {
            $slugs = [];
        }
        $limited = array_slice($slugs, 0, 50);

        return array_values(array_unique(array_merge(['*'], $limited)));
    }

    private function shouldIncludeAccessTokenInJson(Request $request): bool
    {
        if (config('security.api_token_http_only', true) === false) {
            return true;
        }

        if ((bool) config('security.api_token_expose_in_json', false)) {
            return true;
        }

        if (in_array((string) config('app.env'), ['local', 'testing'], true)) {
            return true;
        }

        return (bool) config('security.api_machine_client_bearer', false)
            && strtolower((string) $request->header('X-API-Client', '')) === 'machine';
    }

    private function withApiTokenCookie(Request $request, JsonResponse $response, string $plainToken, ?int $cookieMinutes = null): JsonResponse
    {
        $minutes = $cookieMinutes ?? max(1, (int) config('sanctum.expiration', 10080));
        $name = (string) config('sanctum.api_token_cookie', 'crm_api_token');
        $path = (string) config('sanctum.api_token_cookie_path', '/api');

        return $response->withCookie(cookie(
            $name,
            $plainToken,
            $minutes,
            $path,
            null,
            $request->secure(),
            true,
            false,
            $this->apiTokenCookieSameSite()
        ));
    }

    private function withoutApiTokenCookie(Request $request, JsonResponse $response): JsonResponse
    {
        $name = (string) config('sanctum.api_token_cookie', 'crm_api_token');
        $path = (string) config('sanctum.api_token_cookie_path', '/api');

        return $response->withCookie(cookie(
            $name,
            '',
            -2628000,
            $path,
            null,
            $request->secure(),
            true,
            false,
            $this->apiTokenCookieSameSite()
        ));
    }

    private function apiTokenCookieSameSite(): string
    {
        $configured = config('security.api_token_cookie_same_site');
        if (is_string($configured) && $configured !== '') {
            return strtolower($configured);
        }

        return app()->environment('production') ? 'strict' : 'lax';
    }

    private function getUserAbilityRules(User $user): array
    {
        if ($user->isSuperAdminOrAdmin()) {
            return [
                ['action' => 'manage', 'subject' => 'all'],
            ];
        }

        if ($user->role === 'staff') {
            return [
                ['action' => 'read', 'subject' => 'all'],
                ['action' => 'create', 'subject' => 'Client'],
                ['action' => 'update', 'subject' => 'Client'],
                ['action' => 'read', 'subject' => 'Admin'],
            ];
        }

        if ($user->role === 'client') {
            return [
                ['action' => 'read', 'subject' => 'AclDemo'],
            ];
        }

        return [
            ['action' => 'read', 'subject' => 'Auth'],
        ];
    }
}
