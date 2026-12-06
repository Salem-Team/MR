<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * حسابات ثابتة لاختبارات QA / Playwright / k6 (يُفضّل بعد RolesAndPermissionsSeeder).
 *
 * التشغيل: QA_SEED_USERS=true php artisan db:seed --class=QaCertificationUsersSeeder
 */
class QaCertificationUsersSeeder extends Seeder
{
    public function run(): void
    {
        $tenantAttrs = Schema::hasColumn('users', 'tenant_id') ? ['tenant_id' => 1] : [];

        $superPass = (string) env('QA_SUPER_PASSWORD', 'QaSuper_Cert_2026!');
        $normalPass = (string) env('QA_NORMAL_PASSWORD', 'QaNormal_Cert_2026!');
        $restrictedPass = (string) env('QA_RESTRICTED_PASSWORD', 'QaRestricted_Cert_2026!');

        $rows = [
            ['email' => 'qa.super@tenant.example.test', 'password' => $superPass, 'role' => 'superadmin', 'name' => 'QA Super Admin', 'last_name' => 'Admin'],
            ['email' => 'qa.normal@tenant.example.test', 'password' => $normalPass, 'role' => 'staff', 'name' => 'QA Staff (limited)', 'last_name' => 'Staff'],
            ['email' => 'qa.restricted@tenant.example.test', 'password' => $restrictedPass, 'role' => 'client', 'name' => 'QA Client (restricted)', 'last_name' => 'Client'],
        ];

        foreach ($rows as $row) {
            $this->upsertQaUser($row, $tenantAttrs);
        }

        if (filter_var(env('QA_SEED_K6_POOL', false), FILTER_VALIDATE_BOOLEAN)) {
            $poolPass = (string) env('QA_K6_POOL_PASSWORD', $superPass);
            $poolCount = max(1, min(150, (int) env('QA_K6_POOL_COUNT', 100)));
            $roleSlug = (string) env('QA_K6_POOL_ROLE', 'superadmin');
            for ($i = 1; $i <= $poolCount; $i++) {
                $email = sprintf('qa.k6.%03d@tenant.example.test', $i);
                $this->upsertQaUser([
                    'email' => $email,
                    'password' => $poolPass,
                    'role' => $roleSlug,
                    'name' => 'K6 Pool '.$i,
                    'last_name' => 'Load',
                ], $tenantAttrs);
            }
        }

        Cache::forget('app_permission_slugs');
    }

    /**
     * @param  array{email: string, password: string, role: string, name: string, last_name: string}  $row
     * @param  array<string, int>  $tenantAttrs
     */
    private function upsertQaUser(array $row, array $tenantAttrs): void
    {
        $user = User::updateOrCreate(
            ['email' => $row['email']],
            array_merge([
                'name' => $row['name'],
                'first_name' => 'QA',
                'last_name' => $row['last_name'],
                'password' => Hash::make($row['password']),
                'role' => $row['role'],
                'status' => 'active',
                'email_verified_at' => now(),
            ], $tenantAttrs)
        );

        $role = Role::query()->where('slug', $row['role'])->first();
        if ($role !== null && ! $user->roles()->where('roles.id', $role->id)->exists()) {
            $user->assignRole($role->id);
        }
    }
}
