<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * سجل أمني للمستخدم: دخول، خروج، جهاز، IP، موقع تقريبي، تغيير كلمة المرور، فشل الدخول.
 */
class UserSecurityActivityService
{
    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('user_security_events');
        } catch (Throwable) {
            return false;
        }
    }

    public static function recordLogin(User $user, ?Request $request = null): void
    {
        if (! self::tableReady()) {
            return;
        }
        $req = $request ?? request();
        try {
            $ip = $req->ip();
            UserSecurityEvent::create([
                'user_id' => $user->id,
                'session_id' => $req->session()->getId(),
                'event_type' => UserSecurityEvent::TYPE_LOGIN,
                'ip_address' => $ip,
                'user_agent' => $req->userAgent(),
                'device_label' => self::deviceLabelFromUserAgent($req->userAgent()),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Same as recordLogin but for queued/off-request paths (login side-effects job).
     */
    public static function recordLoginWithContext(User $user, string $sessionId, ?string $ip, ?string $userAgent): void
    {
        if (! self::tableReady()) {
            return;
        }
        try {
            UserSecurityEvent::create([
                'user_id' => $user->id,
                'session_id' => $sessionId !== '' ? $sessionId : null,
                'event_type' => UserSecurityEvent::TYPE_LOGIN,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'device_label' => self::deviceLabelFromUserAgent($userAgent),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function recordLogout(User $user, ?string $sessionId = null, ?array $meta = null, ?Request $request = null): void
    {
        if (! self::tableReady()) {
            return;
        }
        $req = $request ?? request();
        try {
            $sid = $sessionId ?? $req->session()->getId();
            UserSecurityEvent::create([
                'user_id' => $user->id,
                'session_id' => $sid,
                'event_type' => UserSecurityEvent::TYPE_LOGOUT,
                'ip_address' => $req->ip(),
                'user_agent' => $req->userAgent(),
                'device_label' => self::deviceLabelFromUserAgent($req->userAgent()),
                'location_summary' => self::locationSummaryForIp($req->ip()),
                'meta' => $meta,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function recordPasswordChanged(User $user, string $via = 'account_settings', ?Request $request = null): void
    {
        if (! self::tableReady()) {
            return;
        }
        $req = $request ?? request();
        try {
            $ip = $req->ip();
            UserSecurityEvent::create([
                'user_id' => $user->id,
                'session_id' => $req->session()->getId(),
                'event_type' => UserSecurityEvent::TYPE_PASSWORD_CHANGED,
                'ip_address' => $ip,
                'user_agent' => $req->userAgent(),
                'device_label' => self::deviceLabelFromUserAgent($req->userAgent()),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => ['via' => $via],
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function recordPasswordReset(User $user, ?Request $request = null): void
    {
        if (! self::tableReady()) {
            return;
        }
        $req = $request ?? request();
        try {
            $ip = $req->ip();
            UserSecurityEvent::create([
                'user_id' => $user->id,
                'session_id' => null,
                'event_type' => UserSecurityEvent::TYPE_PASSWORD_RESET,
                'ip_address' => $ip,
                'user_agent' => $req->userAgent(),
                'device_label' => self::deviceLabelFromUserAgent($req->userAgent()),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => ['via' => 'forgot_password_flow'],
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * محاولة دخول فاشلة: يربط بالمستخدم إن وُجد البريد في النظام.
     */
    public static function recordLoginFailed(?string $email, ?Request $request = null): void
    {
        if (! self::tableReady()) {
            return;
        }
        $req = $request ?? request();
        try {
            $ip = $req->ip();
            $userId = null;
            if ($email) {
                $userId = User::query()->where('email', $email)->value('id');
            }
            UserSecurityEvent::create([
                'user_id' => $userId,
                'session_id' => null,
                'event_type' => UserSecurityEvent::TYPE_LOGIN_FAILED,
                'ip_address' => $ip,
                'user_agent' => $req->userAgent(),
                'device_label' => self::deviceLabelFromUserAgent($req->userAgent()),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => array_filter(['email' => $email]),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Failed login row from queued handler (no HTTP request).
     */
    public static function recordLoginFailedWithContext(?string $email, ?string $ip, ?string $userAgent): void
    {
        if (! self::tableReady()) {
            return;
        }
        try {
            $userId = null;
            if ($email) {
                $userId = User::query()->where('email', $email)->value('id');
            }
            UserSecurityEvent::create([
                'user_id' => $userId,
                'session_id' => null,
                'event_type' => UserSecurityEvent::TYPE_LOGIN_FAILED,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'device_label' => self::deviceLabelFromUserAgent($userAgent),
                'location_summary' => self::locationSummaryForIp($ip),
                'meta' => array_filter(['email' => $email]),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function deviceLabelFromUserAgent(?string $ua): string
    {
        if ($ua === null || $ua === '') {
            return 'جهاز غير معروف';
        }
        $browser = 'متصفح غير معروف';
        if (preg_match('/Edg\/([\d.]+)/i', $ua)) {
            $browser = 'Microsoft Edge';
        } elseif (preg_match('/OPR\/|Opera\//i', $ua)) {
            $browser = 'Opera';
        } elseif (preg_match('/Chrome\/([\d.]+)/i', $ua) && ! preg_match('/Edg\//i', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Firefox\/([\d.]+)/i', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Safari\/([\d.]+)/i', $ua) && ! preg_match('/Chrome\//i', $ua)) {
            $browser = 'Safari';
        }

        $os = 'نظام غير معروف';
        if (preg_match('/Windows NT 10\.|Windows NT 11\./i', $ua)) {
            $os = 'Windows 10/11';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $os = 'Windows 8.1';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $os = 'Windows 7';
        } elseif (preg_match('/Android\s*([\d.]+)?/i', $ua, $m)) {
            $os = 'Android'.(! empty($m[1]) ? ' '.$m[1] : '');
        } elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) {
            $os = preg_match('/iPad/i', $ua) ? 'iPadOS / iOS' : 'iOS';
        } elseif (preg_match('/Mac OS X/i', $ua)) {
            $os = 'macOS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $os = 'Linux';
        }

        return $browser.' — '.$os;
    }

    public static function locationSummaryForIp(?string $ip): ?string
    {
        if (! config('user_security.geo_lookup_enabled', true)) {
            return null;
        }
        if ($ip === null || $ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
            return 'جهاز محلي (localhost)';
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return 'شبكة داخلية / VPN';
        }

        $ttl = max(60, (int) config('user_security.geo_cache_ttl_seconds', 86_400));
        $cacheKey = 'user_security_geo:'.hash('sha256', $ip);

        return Cache::remember($cacheKey, $ttl, function () use ($ip) {
            try {
                $res = Http::timeout(2)->connectTimeout(2)->get('https://ipapi.co/'.$ip.'/json/');
                if (! $res->successful()) {
                    return null;
                }
                $data = $res->json();
                if (! is_array($data) || ! empty($data['error'])) {
                    return null;
                }
                $city = isset($data['city']) && is_string($data['city']) ? trim($data['city']) : '';
                $country = isset($data['country_name']) && is_string($data['country_name'])
                    ? trim($data['country_name'])
                    : (isset($data['country']) && is_string($data['country']) ? trim($data['country']) : '');

                if ($city !== '' && $country !== '') {
                    return $city.'، '.$country;
                }
                if ($country !== '') {
                    return $country;
                }

                return null;
            } catch (Throwable) {
                return null;
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public static function eventLabel(string $type, ?array $meta): string
    {
        return match ($type) {
            UserSecurityEvent::TYPE_LOGIN => 'تسجيل دخول ناجح',
            UserSecurityEvent::TYPE_LOGOUT => isset($meta['reason']) && $meta['reason'] === 'account_disabled'
                ? 'تسجيل خروج (تم تعطيل الحساب)'
                : 'تسجيل خروج',
            UserSecurityEvent::TYPE_PASSWORD_CHANGED => 'تغيير كلمة المرور',
            UserSecurityEvent::TYPE_PASSWORD_RESET => 'إعادة تعيين كلمة المرور (نسيت كلمة المرور)',
            UserSecurityEvent::TYPE_LOGIN_FAILED => 'محاولة دخول فاشلة',
            default => $type,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function toInertiaEventRow(UserSecurityEvent $e, string $currentSessionId): array
    {
        return [
            'id' => $e->id,
            'event_type' => $e->event_type,
            'event_label' => self::eventLabel($e->event_type, $e->meta),
            'ip_address' => $e->ip_address,
            'device_label' => $e->device_label,
            'location_summary' => $e->location_summary,
            'session_id' => $e->session_id,
            'is_current_session' => $e->session_id !== null
                && $e->session_id === $currentSessionId
                && $e->event_type !== UserSecurityEvent::TYPE_LOGOUT,
            'meta' => $e->meta,
            'created_at' => $e->created_at?->toIso8601String(),
            'created_at_human' => $e->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function inertiaEventsForUser(User $user, string $currentSessionId, int $limit): \Illuminate\Support\Collection
    {
        if (! self::tableReady()) {
            return collect();
        }
        $limit = max(1, min(200, $limit));

        return UserSecurityEvent::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (UserSecurityEvent $e) => self::toInertiaEventRow($e, $currentSessionId));
    }
}
