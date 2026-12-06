<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\UserSecurityActivityService;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        validate_array($input, [
            'password' => $this->passwordRules(),
        ]);

        $data = [
            'password' => Hash::make($input['password']),
        ];
        if (strtolower((string) $user->role) === 'client') {
            $data['portal_password_recoverable'] = $input['password'];
        }
        $user->forceFill($data)->save();

        UserSecurityActivityService::recordPasswordReset($user);
    }
}
