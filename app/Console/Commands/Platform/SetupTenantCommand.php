<?php

declare(strict_types=1);

namespace App\Console\Commands\Platform;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Platform\Tenancy;
use Database\Seeders\AwardTypesSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\LeaveTypesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;

/** Essential rows for a new company and its first admin; no demo data. Called by TenantProvisioner inside the tenant. */
class SetupTenantCommand extends Command
{
    protected $signature = 'tenants:setup';

    protected $description = 'Seed the current tenant (PLATFORM_TENANT) with roles, reference data and its first admin';

    protected $hidden = true;

    public function handle(): int
    {
        $tenant = Tenancy::current();
        if ($tenant === null) {
            $this->error('PLATFORM_TENANT is not set.');

            return self::FAILURE;
        }

        $company = Tenant::query()->orderBy('id')->firstOrFail();
        $company->update(['name' => $tenant->name]);

        foreach ([RolesAndPermissionsSeeder::class, LeaveTypesSeeder::class, AwardTypesSeeder::class, ChartOfAccountsSeeder::class] as $seeder) {
            $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
        }

        if (! User::query()->where('email', $tenant->owner_email)->exists()) {
            $owner = new User;
            $owner->forceFill([
                'name' => $tenant->owner_name,
                'email' => $tenant->owner_email,
                'password' => $tenant->owner_password, // already hashed
                'role' => 'superadmin',
                'status' => 'active',
                'tenant_id' => $company->id,
                'email_verified_at' => now(),
            ])->save();
            $owner->roles()->syncWithoutDetaching([Role::query()->where('slug', 'superadmin')->value('id')]);
        }

        return self::SUCCESS;
    }
}
