<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Shared password policy (NIST SP 800-63B / OWASP ASVS aligned complexity floor).
 */
final class PasswordRules
{
    /**
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    public static function required(): array
    {
        return [
            'required',
            'string',
            Password::min(8)
                ->mixedCase()
                ->numbers()
                ->symbols(),
        ];
    }

    /**
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    public static function requiredConfirmed(): array
    {
        return array_merge(self::required(), ['confirmed']);
    }
}
