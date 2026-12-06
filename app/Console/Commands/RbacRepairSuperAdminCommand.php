<?php

namespace App\Console\Commands;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * استعادة وصول السوبر أدمن في الإنتاج عند فقدان ربط user_role أو عمود role خاطئ.
 *
 * تشغيل: php artisan rbac:repair-superadmin admin@example.com --sync-all-permissions
 */
class RbacRepairSuperAdminCommand extends Command
{
    protected $signature = 'rbac:repair-superadmin
        {email : Email of the super admin user}
        {--sync-all-permissions : Attach all active permissions to the superadmin role}';

    protected $description = 'Attach superadmin role to user, normalize users.role, optionally sync all permissions to superadmin role, clear RBAC/auth caches.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user === null) {
            $this->error("User not found: {$email}");

            return self::FAILURE;
        }

        $role = Role::query()->where('slug', 'superadmin')->whereNull('deleted_at')->first();
        if ($role === null) {
            $this->error('Role with slug "superadmin" not found. Run: php artisan db:seed --class=RolesAndPermissionsSeeder --force');

            return self::FAILURE;
        }

        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            $user->assignRole($role->id);
            $this->info('Attached superadmin role (user_role).');
        } else {
            $this->info('User already linked to superadmin role.');
        }

        $user->role = 'superadmin';
        $user->save();

        if ($this->option('sync-all-permissions')) {
            $ids = Permission::query()->where('is_active', true)->pluck('id')->all();
            $role->assignPermissions($ids);
            $this->info('Synced '.count($ids).' active permissions onto superadmin role.');
        }

        $user->clearPermissionSlugsCache();
        HandleInertiaRequests::forgetAllAuthUserCaches();

        $this->warn('On the server run: php artisan optimize:clear (and restart PHP-FPM / Octane if applicable).');

        return self::SUCCESS;
    }
}
