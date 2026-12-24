<?php

namespace App\Actions\Fortify;

use App\Models\Client;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, string>  $input
     */
    public function update(User $user, array $input): void
    {
        validate_array_bag('updateProfileInformation', $input, [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                // عميل يدخل برقم هاتفه يحفظ بياناته دون بريد
                ...($user->isPortalClient() && ($input['email'] ?? null) === $user->email ? [] : ['email']),
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
        ]);

        $previousEmailLower = strtolower(trim((string) $user->email));

        if ($input['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $input);
            $this->syncLinkedClientEmailFromPortalUser($user->fresh(), $previousEmailLower);
        } else {
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
            ])->save();
            $this->syncLinkedClientEmailFromPortalUser($user, $previousEmailLower);
        }
    }

    /**
     * عندما يغيّر عميل بريده من البوابة، يُحدَّث سجل العميل ليبقى الربط بالبريد متطابقاً.
     */
    private function syncLinkedClientEmailFromPortalUser(User $user, string $previousEmailLower): void
    {
        if (strtolower((string) $user->role) !== 'client') {
            return;
        }
        $newEmail = strtolower(trim((string) $user->email));
        if ($newEmail === $previousEmailLower || $newEmail === '') {
            return;
        }
        $client = $user->portal_client_id
            ? Client::query()->find($user->portal_client_id)
            : Client::query()->where('email', $previousEmailLower)->first();
        if ($client === null && $previousEmailLower !== '') {
            $client = Client::query()->whereRaw('LOWER(email) = ?', [$previousEmailLower])->first();
        }
        if ($client !== null) {
            $client->update(['email' => $user->email]);
        }
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  array<string, string>  $input
     */
    protected function updateVerifiedUser(User $user, array $input): void
    {
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
