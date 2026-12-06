<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Runtime security helpers (defense in depth; do not rely on config cache alone).
 */
final class Security
{
    public static function allowsPublicApiRegistration(): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        return (bool) config('security.allow_public_registration', false);
    }

    public static function forceApiLoginRateLimit(): bool
    {
        if (app()->environment('production')) {
            return true;
        }

        return (bool) config('security.force_api_login_rate_limit', true);
    }
}
