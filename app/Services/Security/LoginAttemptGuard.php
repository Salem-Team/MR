<?php

declare(strict_types=1);

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Progressive login lockout (OWASP ASVS / NIST SP 800-63B style).
 *
 * Tracks failed attempts per normalized email. After max attempts within a window,
 * locks the identity for an escalating duration. Successful auth clears counters.
 */
final class LoginAttemptGuard
{
    public function enabled(): bool
    {
        return (bool) config('security.login_lockout.enabled', true);
    }

    public function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    public function isLocked(string $email): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $key = $this->lockedKey($this->normalizeEmail($email));

        return Cache::has($key);
    }

    public function availableIn(string $email): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $normalized = $this->normalizeEmail($email);
        $until = Cache::get($this->lockedUntilKey($normalized));
        if (is_numeric($until)) {
            return max(0, (int) $until - time());
        }

        return $this->isLocked($email)
            ? max(1, (int) config('security.login_lockout.base_lock_seconds', 60))
            : 0;
    }

    /**
     * @throws ValidationException
     */
    public function assertNotLocked(string $email): void
    {
        if (! $this->isLocked($email)) {
            return;
        }

        $seconds = max(1, $this->availableIn($email));

        throw ValidationException::withMessages([
            'email' => [$this->tooManyAttemptsMessage($seconds)],
        ]);
    }

    public function recordFailure(string $email, ?string $ip = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return;
        }

        $attemptsKey = $this->attemptsKey($normalized);
        $window = max(60, (int) config('security.login_lockout.attempt_window_seconds', 900));
        $maxAttempts = max(1, (int) config('security.login_lockout.max_attempts', 5));

        $attempts = (int) Cache::get($attemptsKey, 0) + 1;
        Cache::put($attemptsKey, $attempts, now()->addSeconds($window));

        if ($attempts < $maxAttempts) {
            return;
        }

        $lockoutsKey = $this->lockoutsKey($normalized);
        $lockoutCount = (int) Cache::get($lockoutsKey, 0);
        $durations = config('security.login_lockout.lock_seconds', [60, 300, 900, 3600]);
        if (! is_array($durations) || $durations === []) {
            $durations = [60, 300, 900, 3600];
        }
        $durations = array_values(array_map('intval', $durations));
        $index = min($lockoutCount, count($durations) - 1);
        $lockSeconds = max(30, $durations[$index]);

        $until = time() + $lockSeconds;
        Cache::put($this->lockedKey($normalized), true, now()->addSeconds($lockSeconds));
        Cache::put($this->lockedUntilKey($normalized), $until, now()->addSeconds($lockSeconds));
        Cache::put($lockoutsKey, $lockoutCount + 1, now()->addDay());
        Cache::forget($attemptsKey);

        Log::warning('Login lockout engaged', [
            'email' => $normalized,
            'ip' => $ip,
            'lock_seconds' => $lockSeconds,
            'lockout_count' => $lockoutCount + 1,
        ]);

        AuthAuditLogger::record(
            null,
            null,
            null,
            'login_lockout',
            (string) ($ip ?? ''),
            '',
            [
                'email' => $normalized,
                'lock_seconds' => $lockSeconds,
                'lockout_count' => $lockoutCount + 1,
            ]
        );
    }

    public function clear(string $email): void
    {
        if (! $this->enabled()) {
            return;
        }

        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return;
        }

        Cache::forget($this->attemptsKey($normalized));
        Cache::forget($this->lockedKey($normalized));
        Cache::forget($this->lockedUntilKey($normalized));
        Cache::forget($this->lockoutsKey($normalized));
    }

    public function tooManyAttemptsMessage(int $seconds): string
    {
        return 'تم تجاوز عدد محاولات تسجيل الدخول. يرجى المحاولة بعد '.$seconds.' ثانية.';
    }

    private function attemptsKey(string $email): string
    {
        return 'login.lockout.attempts:'.$email;
    }

    private function lockedKey(string $email): string
    {
        return 'login.lockout.locked:'.$email;
    }

    private function lockedUntilKey(string $email): string
    {
        return 'login.lockout.until:'.$email;
    }

    private function lockoutsKey(string $email): string
    {
        return 'login.lockout.count:'.$email;
    }
}
