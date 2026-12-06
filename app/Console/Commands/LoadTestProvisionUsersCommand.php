<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\LoadTestStaffRoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Create isolated load-test staff users (@system.local) for k6 real-user flows.
 *
 * Staging: run without --force. Production: requires --force (prefer staging per runbook).
 *
 * After provision, set on the k6 runner, for example:
 *   SANCTUM_STATEFUL_DOMAINS (server): must include the hostname you use in ORIGIN_URL
 *   LOADTEST_K6_ORIGIN / ORIGIN_URL: https://your-staging-host (must match stateful domains)
 */
class LoadTestProvisionUsersCommand extends Command
{
    protected $signature = 'loadtest:provision-users
                            {--count=15 : Number of users (10–20 recommended)}
                            {--role=staff : Role slug to assign (fallback: admin if staff missing)}
                            {--tenant= : Tenant slug (default: default or first tenant)}
                            {--tenant-id= : Tenant id (overrides --tenant)}
                            {--with-data : Create one [LOADTEST] client + project for the tenant}
                            {--json-out= : Write credentials JSON array for TEST_USERS_JSON (0600 permissions)}
                            {--force : Allow running in APP_ENV=production}';

    protected $description = 'Provision staff users load_test_user_N@system.local for safe k6 load testing';

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to provision in production without --force. Use staging, or pass --force after explicit approval.');

            return 1;
        }

        $count = max(1, min(100, (int) $this->option('count')));

        $tenant = $this->resolveTenant();
        if ($tenant === null) {
            $this->error('No tenant found. Create a tenant or pass --tenant-id=');

            return 1;
        }

        $preferred = (string) ($this->option('role') ?: 'staff');
        $role = Role::query()->where('slug', $preferred)->first()
            ?? Role::query()->where('slug', 'staff')->first()
            ?? Role::query()->where('slug', 'admin')->first();
        if ($role === null) {
            $this->warn('No staff/admin role in database; running LoadTestStaffRoleSeeder (idempotent, does not detach user roles).');
            $this->call(LoadTestStaffRoleSeeder::class);
            $role = Role::query()->where('slug', $preferred)->first()
                ?? Role::query()->where('slug', 'staff')->first()
                ?? Role::query()->where('slug', 'admin')->first();
        }
        if ($role === null) {
            $this->error('Could not resolve a role after bootstrap. Check: php artisan db:seed --class=LoadTestStaffRoleSeeder');

            return 1;
        }

        $schema = DB::getSchemaBuilder();
        $tenantIdColumn = $schema->hasColumn('users', 'tenant_id');
        $mustChangeColumn = $schema->hasColumn('users', 'must_change_password');

        $credentials = [];
        $firstUserId = null;

        DB::transaction(function () use ($count, $role, $tenant, $tenantIdColumn, $mustChangeColumn, &$credentials, &$firstUserId): void {
            for ($i = 1; $i <= $count; $i++) {
                $email = 'load_test_user_'.$i.'@system.local';
                $password = Str::password(20, symbols: true);

                $attrs = [
                    'name' => '[LOADTEST] User '.$i,
                    'first_name' => 'LoadTest',
                    'last_name' => 'User'.$i,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => $role->slug,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ];
                if ($mustChangeColumn) {
                    $attrs['must_change_password'] = false;
                }
                if ($tenantIdColumn) {
                    $attrs['tenant_id'] = $tenant->id;
                }

                $user = User::query()->withTrashed()->updateOrCreate(
                    ['email' => $email],
                    $attrs
                );
                if ($user->trashed()) {
                    $user->restore();
                }
                $user->syncRoles([$role->id]);
                if (! $user->hasPermission('dashboard.view')) {
                    $user->ensureDirectPermission('dashboard.view');
                }

                $firstUserId ??= $user->id;
                $credentials[] = ['email' => $email, 'password' => $password];
            }
        });

        Cache::forget('app_permission_slugs');

        if ($this->option('with-data')) {
            $this->seedLoadTestData($tenant, $firstUserId);
        }

        $this->info('Provisioned '.$count.' user(s). Role: '.$role->slug.'. Tenant: '.$tenant->slug.' (id '.$tenant->id.').');
        $this->newLine();
        $this->warn('Staging / k6 checklist:');
        $this->line('  1. SANCTUM_STATEFUL_DOMAINS must include your public app hostname (same as browser).');
        $this->line('  2. k6: set ORIGIN_URL (or APP_PUBLIC_URL) to https://that-host — required for Sanctum stateful API with session cookies.');
        $this->line('  3. When using loopback TLS + Host header, BASE_URL may be https://127.0.0.1 while ORIGIN_URL is https://your-host.');
        $this->newLine();

        $json = json_encode($credentials, JSON_UNESCAPED_SLASHES);
        $this->line('TEST_USERS_JSON (store securely, do not commit):');
        $this->line($json);

        $out = $this->option('json-out');
        if (is_string($out) && $out !== '') {
            $path = $out;
            if (@file_put_contents($path, $json.PHP_EOL) === false) {
                $this->error('Failed to write --json-out='.$path);

                return 1;
            }
            @chmod($path, 0600);
            $this->info('Wrote credentials to '.$path.' (mode 0600).');
        }

        return 0;
    }

    private function resolveTenant(): ?Tenant
    {
        $tid = $this->option('tenant-id');
        if ($tid !== null && $tid !== '') {
            return Tenant::query()->find((int) $tid);
        }

        $slug = $this->option('tenant');
        if (is_string($slug) && $slug !== '') {
            return Tenant::query()->where('slug', $slug)->first();
        }

        return Tenant::query()->where('slug', 'default')->first()
            ?? Tenant::query()->where('status', 'active')->orderBy('id')->first();
    }

    private function seedLoadTestData(Tenant $tenant, ?int $actorUserId): void
    {
        $prefix = '[LOADTEST]';
        $hasTenantClient = DB::getSchemaBuilder()->hasColumn('clients', 'tenant_id');
        $hasTenantProject = DB::getSchemaBuilder()->hasColumn('projects', 'tenant_id');

        $client = Client::query()->firstOrCreate(
            [
                'email' => 'loadtest-seed-client@system.local',
            ],
            array_filter([
                'tenant_id' => $hasTenantClient ? $tenant->id : null,
                'name' => $prefix.' Seed Client',
                'company' => $prefix,
                'phone' => '01000000000',
                'status' => Client::STATUS_ACTIVE,
            ], static fn ($v) => $v !== null)
        );

        if ($hasTenantClient && (int) $client->tenant_id !== (int) $tenant->id) {
            $client->forceFill(['tenant_id' => $tenant->id])->saveQuietly();
        }

        $code = 'LOADTEST-PRJ-'.str_pad((string) $tenant->id, 4, '0', STR_PAD_LEFT);
        Project::query()->firstOrCreate(
            ['code' => $code],
            array_filter([
                'tenant_id' => $hasTenantProject ? $tenant->id : null,
                'name' => $prefix.' Seed Project',
                'description' => 'Isolated row for k6 list endpoints',
                'client_id' => $client->id,
                'status' => 'planning',
                'start_date' => now()->toDateString(),
                'created_by' => $actorUserId,
            ], static fn ($v) => $v !== null)
        );

        $this->info('Tagged data: client loadtest-seed-client@system.local, project code '.$code.'.');
    }
}
