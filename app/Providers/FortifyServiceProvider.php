<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Services\Security\LoginAttemptGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Fortify::ignoreRoutes() disables *all* package routes (not a per-name filter).
        // Auth routes are registered manually in routes/web.php (login, logout, 2FA, password).
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // التحقق من الاعتماديات + منع دخول الحسابات غير النشطة + progressive lockout
        Fortify::authenticateUsing(function (Request $request) {
            try {
                /** @var LoginAttemptGuard $lockout */
                $lockout = app(LoginAttemptGuard::class);

                $email = (string) $request->input(Fortify::username(), '');
                if (config('fortify.lowercase_usernames')) {
                    $email = Str::lower($email);
                }
                $email = User::normalizeLogin($email);

                if ($email === '' || ! is_string($request->password)) {
                    return null;
                }

                // Bot honeypot (hidden field on Login.vue) — fail closed without revealing reason.
                $honeypot = trim((string) $request->input('website', ''));
                if ($honeypot !== '') {
                    Log::info('Login honeypot triggered', ['ip' => $request->ip()]);

                    return null;
                }

                $lockout->assertNotLocked($email);

                // One indexed lookup per attempt (users.email is unique). Do not cache the row:
                // caching made account deactivation / password changes visible only after TTL — a security gap under load.
                // Load the full row: Fortify reads two_factor_* and remember_token from it, and a partial select skips 2FA silently.
                $user = User::query()
                    ->where('email', $email)
                    ->first();

                // Constant-time-ish verify: always run bcrypt even when the user is missing.
                $dummyHash = (string) config(
                    'hashing.dummy_verify_hash',
                    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
                );
                $passwordValid = Hash::check((string) $request->password, $user?->password ?? $dummyHash);

                if (! $user instanceof User || ! $passwordValid) {
                    $lockout->recordFailure($email, $request->ip());

                    return null;
                }

                // نفس منطق User::isActive() (العمود null أو غير مضبوط لا يُعامل كـ «غير نشط» خطأً)
                if (! $user->isActive()) {
                    // Correct password but inactive — do not escalate lockout; still block login.
                    throw ValidationException::withMessages([
                        Fortify::username() => ['تعذّر تسجيل الدخول. يرجى الاتصال بالدعم.'],
                    ]);
                }

                $lockout->clear($email);

                return $user;
            } catch (ValidationException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::error('Login authentication failed unexpectedly', [
                    'email' => (string) $request->input(Fortify::username(), ''),
                    'ip' => $request->ip(),
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ]);

                return null;
            }
        });

        // Rate Limiting: افتراضي لكل بريد|IP؛ من IP موثوق (اختبار حمل من VPS) حد أعلى ومفتاح لكل IP
        RateLimiter::for('login', function (Request $request) {
            $ip = (string) $request->ip();
            $trusted = is_array(config('resilience.web_throttle_trusted_ips'))
                && in_array($ip, config('resilience.web_throttle_trusted_ips'), true);
            $perMinute = $trusted
                ? (int) config('resilience.fortify_login_per_minute_trusted_ip', 2500)
                : (int) config('resilience.fortify_login_per_minute', 10);
            $perMinute = max(1, $perMinute);
            $throttleKey = $trusted
                ? ('fortify-login:trusted:'.$ip)
                : Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$ip);

            return Limit::perMinute($perMinute)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // POST /login only (see routes/web.php): per-IP ceiling so one address cannot monopolize bcrypt workers.
        RateLimiter::for('login-post-ip', function (Request $request) {
            $ip = (string) $request->ip();
            $trusted = is_array(config('resilience.web_throttle_trusted_ips'))
                && in_array($ip, config('resilience.web_throttle_trusted_ips'), true);
            $cap = $trusted
                ? (int) config('resilience.login_post_ip_per_minute_trusted', 6000)
                : (int) config('resilience.login_post_ip_per_minute', 20);
            if ($cap <= 0) {
                return Limit::none();
            }

            return Limit::perMinute(max(1, $cap))->by('login-post-ip:'.$ip);
        });

        // Inertia Views
        Fortify::loginView(function () {
            return Inertia::render('Auth/Login', [
                'canResetPassword' => true,
                'status' => session('status'),
            ]);
        });

        Fortify::registerView(function () {
            return Inertia::render('Auth/Register');
        });

        Fortify::requestPasswordResetLinkView(function () {
            return Inertia::render('Auth/ForgotPasswordRequest', [
                'status' => session('status'),
            ]);
        });

        Fortify::resetPasswordView(function (Request $request) {
            return Inertia::render('Auth/ResetPassword', [
                'email' => $request->email,
                'token' => $request->route('token'),
            ]);
        });

        Fortify::verifyEmailView(function () {
            return Inertia::render('Auth/VerifyEmail', [
                'status' => session('status'),
            ]);
        });

        Fortify::confirmPasswordView(function () {
            return Inertia::render('Auth/ConfirmPassword');
        });

        Fortify::twoFactorChallengeView(function () {
            return Inertia::render('Auth/TwoFactorChallenge');
        });
    }
}
