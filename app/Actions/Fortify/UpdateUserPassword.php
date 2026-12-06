<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Api\ApiRefreshTokenService;
use App\Services\UserSecurityActivityService;
use App\Services\UserSessionRegistry;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and update the user's password.
     *
     * @param  array<string, string>  $input
     */
    public function update(User $user, array $input): void
    {
        validate_array_bag('updatePassword', $input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ], [
            'current_password.current_password' => __('validation.current_password'),
        ]);

        $data = [
            'password' => Hash::make($input['password']),
            'must_change_password' => false,
        ];
        if (strtolower((string) $user->role) === 'client') {
            $data['portal_password_recoverable'] = $input['password'];
        }
        $user->forceFill($data)->save();

        $tokenIds = $user->tokens()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        UserSessionRegistry::deleteByAccessTokenIds($tokenIds);
        $user->tokens()->delete();
        if ((bool) config('security.api_refresh_tokens_enabled', false)) {
            app(ApiRefreshTokenService::class)->revokeForUser((int) $user->id);
        }

        UserSecurityActivityService::recordPasswordChanged($user, 'account_settings');
    }
}
