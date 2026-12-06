<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class DenyUserPermission extends Command
{
    protected $signature = 'permission:deny {user_id} {permission}';

    protected $description = 'Deny a permission for a specific user (overrides role permissions)';

    public function handle()
    {
        $userId = $this->argument('user_id');
        $permission = $this->argument('permission');

        $user = User::find($userId);
        if (! $user) {
            $this->error("User with ID {$userId} not found.");

            return 1;
        }

        $currentPermissions = is_array($user->permissions) ? $user->permissions : [];
        $deniedPermission = '!'.$permission;

        if (! in_array($deniedPermission, $currentPermissions)) {
            $currentPermissions[] = $deniedPermission;
            $user->permissions = $currentPermissions;
            $user->save();
            $this->info("Permission '{$permission}' has been denied for user '{$user->name}' (ID: {$user->id}).");
        } else {
            $this->warn("Permission '{$permission}' is already denied for this user.");
        }

        $this->info('Current permissions array: '.json_encode($user->permissions));
        $this->info("Has '{$permission}': ".($user->hasPermission($permission) ? 'YES' : 'NO'));

        return 0;
    }
}
