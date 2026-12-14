<?php

namespace App\Observers;

use App\Models\Designation;
use App\Models\User;
use App\Services\JobTitleSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class UserObserver
{
    /**
     * Fortify login path caches the lightweight user row briefly (see FortifyServiceProvider).
     * Bust it whenever user identity/auth fields change so we never serve stale rows.
     */
    private function forgetLoginUserCache(?string $email): void
    {
        if ($email === null || $email === '') {
            return;
        }

        $normalized = Str::lower($email);
        Cache::forget('auth:login-user:'.sha1($normalized));
    }

    /**
     * Handle the User "created" event.
     */
    public function created(User $user): void
    {
        $this->forgetLoginUserCache($user->email);
        $this->updateDesignationEmployeeCount($user->designation_id);
        if ($user->designation_id) {
            JobTitleSync::applyDesignation($user, null);
        }
    }

    /**
     * Handle the User "updated" event.
     */
    public function updated(User $user): void
    {
        if ($user->isDirty(['email', 'password', 'status', 'role'])) {
            $originalEmail = $user->getOriginal('email');
            if (is_string($originalEmail) && $originalEmail !== '') {
                $this->forgetLoginUserCache($originalEmail);
            }
            $this->forgetLoginUserCache($user->email);
        }

        // Check if designation_id was changed
        if ($user->isDirty('designation_id')) {
            $originalDesignationId = $user->getOriginal('designation_id');
            $newDesignationId = $user->designation_id;

            // Update count for old designation
            $this->updateDesignationEmployeeCount($originalDesignationId);

            // Update count for new designation
            $this->updateDesignationEmployeeCount($newDesignationId);

            // Last: it may save the user again, which resets the dirty state.
            JobTitleSync::applyDesignation($user, $originalDesignationId);
        }
    }

    /**
     * Handle the User "deleted" event.
     */
    public function deleted(User $user): void
    {
        $this->forgetLoginUserCache($user->email);
        $this->updateDesignationEmployeeCount($user->designation_id);
    }

    /**
     * Handle the User "restored" event.
     */
    public function restored(User $user): void
    {
        $this->forgetLoginUserCache($user->email);
        $this->updateDesignationEmployeeCount($user->designation_id);
    }

    /**
     * Update employee count for a designation
     */
    private function updateDesignationEmployeeCount(?int $designationId): void
    {
        if ($designationId) {
            $designation = Designation::find($designationId);
            if ($designation) {
                $designation->updateEmployeeCount();
            }
        }
    }
}
