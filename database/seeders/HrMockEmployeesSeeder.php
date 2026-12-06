<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Tenant;
use App\Models\User;
use App\Support\HrTenantScopedCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * موظفون تجريبيون لاختبار صفحة HR والقوائم على السيرفر.
 *
 * تشغيل (SSH):
 *   php artisan db:seed --class=HrMockEmployeesSeeder
 * أو:
 *   php artisan hr:seed-mock-employees
 *
 * آمن للإعادة: يحدّث نفس البريد إن وُجد.
 */
class HrMockEmployeesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('users')) {
            $this->command?->warn('جدول users غير موجود؛ تخطّي.');

            return;
        }

        $hasTenant = Schema::hasColumn('users', 'tenant_id');
        $tenantId = null;
        if ($hasTenant && Schema::hasTable('tenants')) {
            $tenantId = Tenant::query()->orderBy('id')->value('id');
        }
        if ($hasTenant && $tenantId === null) {
            $tenantId = 1;
        }

        $dept = null;
        $designation = null;

        if (Schema::hasTable('departments')) {
            $dept = Department::withoutGlobalScope('tenant')
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if (! $dept && Schema::hasColumn('departments', 'tenant_id')) {
                $dept = Department::withoutGlobalScope('tenant')->updateOrCreate(
                    [
                        'code' => 'MOCK-HR',
                        'tenant_id' => $tenantId,
                    ],
                    [
                        'name' => 'قسم تجريبي (موك)',
                        'description' => 'أُنشئ لبذور موظفين تجريبيين',
                        'color' => '#7367F0',
                        'is_active' => true,
                    ]
                );
            }
        }

        if (Schema::hasTable('designations')) {
            $designation = Designation::withoutGlobalScope('tenant')
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if (! $designation && Schema::hasColumn('designations', 'tenant_id')) {
                $designation = Designation::withoutGlobalScope('tenant')->updateOrCreate(
                    [
                        'name' => 'محاسب موك',
                        'tenant_id' => $tenantId,
                    ],
                    [
                        'name_ar' => 'محاسب موك',
                        'level' => 'mid',
                        'description' => 'مسمى تجريبي',
                        'is_active' => true,
                    ]
                );
            }
        }

        $rows = [
            ['fn' => 'أحمد', 'ln' => 'الموك 1', 'email' => 'hr-mock-01@invalid.local', 'code' => 'MOCK-EMP-001'],
            ['fn' => 'سارة', 'ln' => 'الموك 2', 'email' => 'hr-mock-02@invalid.local', 'code' => 'MOCK-EMP-002'],
            ['fn' => 'محمد', 'ln' => 'الموك 3', 'email' => 'hr-mock-03@invalid.local', 'code' => 'MOCK-EMP-003'],
            ['fn' => 'نورا', 'ln' => 'الموك 4', 'email' => 'hr-mock-04@invalid.local', 'code' => 'MOCK-EMP-004'],
            ['fn' => 'خالد', 'ln' => 'الموك 5', 'email' => 'hr-mock-05@invalid.local', 'code' => 'MOCK-EMP-005'],
            ['fn' => 'ليلى', 'ln' => 'الموك 6', 'email' => 'hr-mock-06@invalid.local', 'code' => 'MOCK-EMP-006'],
        ];

        $defaultPassword = Hash::make('MockHr2026!');

        foreach ($rows as $row) {
            $name = trim($row['fn'].' '.$row['ln']);
            $payload = [
                'name' => $name,
                'first_name' => $row['fn'],
                'last_name' => $row['ln'],
                'email' => $row['email'],
                'password' => $defaultPassword,
                'role' => 'employee',
                'status' => 'active',
                'employee_code' => $row['code'],
                'email_verified_at' => now(),
            ];
            if ($dept) {
                $payload['department_id'] = $dept->id;
            }
            if ($designation) {
                $payload['designation_id'] = $designation->id;
            }
            if ($hasTenant) {
                $payload['tenant_id'] = $tenantId;
            }

            $existing = User::query()->where('email', $row['email'])->first();
            if ($existing) {
                $patch = [
                    'name' => $payload['name'],
                    'first_name' => $payload['first_name'],
                    'last_name' => $payload['last_name'],
                    'role' => 'employee',
                    'status' => 'active',
                    'employee_code' => $payload['employee_code'],
                    'department_id' => $dept?->id,
                    'designation_id' => $designation?->id,
                ];
                if ($hasTenant) {
                    $patch['tenant_id'] = $tenantId;
                }
                $existing->forceFill($patch)->save();
            } else {
                User::createTrusted($payload);
            }
        }

        HrTenantScopedCache::forgetDepartmentsList(null);
        HrTenantScopedCache::forgetDesignationsList(null);
        if ($tenantId !== null) {
            HrTenantScopedCache::forgetDepartmentsList((int) $tenantId);
            HrTenantScopedCache::forgetDesignationsList((int) $tenantId);
        }

        $this->command?->info('تم إنشاء/تحديث '.count($rows).' موظف موك. كلمة المرور الافتراضية: MockHr2026!');
    }
}
