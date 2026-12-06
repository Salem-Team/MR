<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web rate limit: guests per IP; authenticated users per user id (avoids NAT/office starvation).
 * Superadmin bypass. Tunable via config/resilience.php + env.
 */
class ThrottleWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        if (in_array($path, ['ping', 'up'], true) || str_starts_with($path, 'health')) {
            return $next($request);
        }

        $guestLimit = (int) config('resilience.web_throttle_per_minute', 200);
        $guestLoginLimit = (int) config('resilience.web_throttle_guest_login_per_minute', 900);
        $trustedGuestLimit = (int) config('resilience.web_throttle_trusted_guest_per_minute', 20000);
        $userLimit = (int) config('resilience.web_throttle_user_per_minute', 800);
        $lightUserLimit = (int) config('resilience.web_throttle_light_user_per_minute', 4000);

        $actor = $request->user();
        if ($actor instanceof User && $actor->isSuperAdmin()) {
            return $next($request);
        }

        if ($actor) {
            $useLight = self::isLightRealtimeCompanion($request);
            $key = $useLight ? ('web:light:user:'.$actor->id) : ('web:user:'.$actor->id);
            $maxAttempts = $useLight ? $lightUserLimit : $userLimit;
        } else {
            $ip = (string) $request->ip();
            $trusted = self::isTrustedThrottleIp($ip);
            if ($trusted) {
                $key = 'web:trusted:'.$ip;
                $maxAttempts = $trustedGuestLimit;
            } elseif ($path === 'login') {
                $key = 'web:g:login:'.$ip;
                $maxAttempts = $guestLoginLimit;
            } else {
                $key = 'web:ip:'.$ip;
                $maxAttempts = $guestLimit;
            }
        }

        if ($maxAttempts <= 0) {
            return $next($request);
        }

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $html = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                .'<title>عدد الطلبات كبير</title>'
                .'<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:1rem;}'
                .'h1{color:#b45309;} a{color:#0B2A6F;}</style></head><body>'
                .'<h1>عدد الطلبات كبير</h1><p>يرجى الانتظار '.$seconds.' ثانية ثم <a href="/">إعادة المحاولة</a>.</p></body></html>';

            return response($html, 429)
                ->header('Retry-After', (string) $seconds)
                ->header('Content-Type', 'text/html; charset=utf-8');
        }

        $response = $next($request);
        RateLimiter::hit($key, 60);

        return $response;
    }

    /**
     * High-throughput bucket for push companions (must stay well under abuse thresholds).
     */
    private static function isLightRealtimeCompanion(Request $request): bool
    {
        $path = $request->path();
        if ($path === 'broadcasting/auth') {
            return true;
        }
        if (! $request->isMethod('GET')) {
            return false;
        }

        return $path === 'notifications' || $path === 'dashboard/updates';
    }

    private static function isTrustedThrottleIp(string $ip): bool
    {
        if ($ip === '') {
            return false;
        }
        $trusted = config('resilience.web_throttle_trusted_ips', []);

        return is_array($trusted) && in_array($ip, $trusted, true);
    }
}
