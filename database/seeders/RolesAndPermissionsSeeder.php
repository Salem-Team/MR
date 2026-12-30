<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * All environments: full role definitions, permission assignments, and user_role sync from users.role
     * so production matches local/staging RBAC behavior (Spatie pivot + registry permissions).
     */
    public function run(): void
    {
        $superadminRole = Role::updateOrCreate(
            ['slug' => 'superadmin'],
            [
                'name' => 'Super Administrator',
                'name_ar' => 'مدير عام',
                'description' => 'Full system access — all permission types (canonical top role).',
                'description_ar' => 'صلاحيات كاملة على النظام بكل أنواعها (الدور الأساسي الأعلى).',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $permissions = PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::grantSuperAdminAllRegistryPermissions($permissions);

        $adminRole = Role::updateOrCreate(
            ['slug' => 'admin'],
            [
                'name' => 'Administrator',
                'name_ar' => 'مدير',
                'description' => 'Administrative access to manage system',
                'description_ar' => 'وصول إداري لإدارة النظام',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $managerRole = Role::updateOrCreate(
            ['slug' => 'manager'],
            [
                'name' => 'Manager',
                'name_ar' => 'مدير وحدة',
                'description' => 'Operational manager — same permission bundle as staff (legacy slug).',
                'description_ar' => 'مدير تشغيلي — نفس حزمة صلاحيات الموظف الإداري (معرّف قديم).',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        $branchManagerRole = Role::updateOrCreate(
            ['slug' => 'branch_manager'],
            [
                'name' => 'Branch Manager',
                'name_ar' => 'مدير فرع',
                'description' => 'Manages clients and employees for their branch only (requires branch_id on user).',
                'description_ar' => 'إدارة بيانات العملاء والموظفين للفرع التابع له فقط (يُربَط حسابه بفرع).',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $staffRole = Role::updateOrCreate(
            ['slug' => 'staff'],
            [
                'name' => 'Staff',
                'name_ar' => 'موظف',
                'description' => 'Staff member with limited administrative access',
                'description_ar' => 'عضو موظف مع وصول إداري محدود',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        $employeeRole = Role::updateOrCreate(
            ['slug' => 'employee'],
            [
                'name' => 'Employee',
                'name_ar' => 'موظف',
                'description' => 'Portal employee: assigned work, HR self-service, read-only awards list, no finance admin.',
                'description_ar' => 'موظف: مشاريعه ومهامه ومهام HR الذاتية؛ عرض الجوائز للجميع دون تعديل؛ لا إدارة مالية عامة.',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        $clientRole = Role::updateOrCreate(
            ['slug' => 'client'],
            [
                'name' => 'Client',
                'name_ar' => 'عميل',
                'description' => 'Portal client: own accounts, files, tasks (view), invoices, settlements, complaints.',
                'description_ar' => 'عميل: حساباته ومشاريعه ومهامه (عرض) وفواتيره وتسوياته وشكاويه حسب ربط الأدمن.',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        $partnerRole = Role::updateOrCreate(
            ['slug' => 'partner'],
            [
                'name' => 'Partner',
                'name_ar' => 'شريك',
                'description' => 'Business partner with shared access',
                'description_ar' => 'شريك تجاري مع وصول مشترك',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        // Assign admin permissions (كل شيء ما عدا حذف أدوار النظام)
        // تعريف الأدوار/الصلاحيات ومصفوفة الربط: للمدير العام فقط — settings.*.manage
        // قسم «يثق بنا» على اللاندينغ: سوبر أدمن فقط (إدارة محتوى الموقع الحساس)
        $adminPermissions = array_filter($permissions, function ($key) {
            return ! str_starts_with($key, 'settings.roles.delete')
                && ! str_starts_with($key, 'landing.trusted.')
                && ! str_starts_with($key, 'landing.footer.')
                && $key !== 'finance.custodies.approve'
                && ! in_array($key, ['finance.figures.hidden', 'clients.own_only', 'clients.profile.hidden'], true) // قيود لا امتيازات
                && $key !== 'clients.copy_portal_credentials'
                && $key !== 'hr.employees.copy_credentials'
                && $key !== 'settings.permissions.manage'
                && $key !== 'settings.roles.manage';
        }, ARRAY_FILTER_USE_KEY);
        $adminRole->assignPermissions(array_column($adminPermissions, 'id'));

        // Assign staff permissions (view and edit, no delete; no landing/site content management by default)
        $staffPermissions = array_filter($permissions, function ($key) {
            // إعدادات النظام: عرض فقط (لا تعديل أدوار/صلاحيات من واجهة الموظف الإداري)
            if (str_starts_with($key, 'settings.') && ! preg_match('/^settings\.[a-z_.]+\.view$/', $key)) {
                return false;
            }
            if (str_starts_with($key, 'landing.')) {
                return false;
            }
            // المقايسة فيها أسعار: تُمنح صراحةً من صفحة الأدوار
            if (str_starts_with($key, 'clients.boq.')) {
                return false;
            }
            // أقسام عرض 3D تُمنح صراحةً من صفحة الأدوار
            if (str_starts_with($key, 'finance.price_quotes.offer3d.')) {
                return false;
            }
            // إدارة مراحل الرحلة تُمنح صراحةً من صفحة الأدوار
            if (str_starts_with($key, 'clients.stages.')) {
                return false;
            }
            if (str_starts_with($key, 'site.')) {
                return false;
            }
            // Audit / observability UI: admin-level only (not staff/manager/partner)
            if (str_starts_with($key, 'audit_logs.')) {
                return false;
            }
            if ($key === 'hr.employees.copy_credentials') {
                return false;
            }
            if (str_ends_with($key, '.export')) {
                if (str_starts_with($key, 'users.')
                    || str_starts_with($key, 'settings.')
                    || str_starts_with($key, 'landing.')) {
                    return false;
                }

                return true;
            }

            return str_contains($key, '.view')
                || str_contains($key, '.edit')
                || str_contains($key, '.create');
        }, ARRAY_FILTER_USE_KEY);
        // الموظف لا يرى رواتب غيره ولا يعدّلها؛ المدير والشريك كما هم
        $staffRole->assignPermissions(array_column(array_diff_key($staffPermissions, array_flip([
            'hr.reports.view',
            'hr.salaries.view_all', 'hr.salaries.create', 'hr.salaries.edit', 'hr.salaries.approve',
        ])), 'id'));

        // Manager: same as staff (view, create, edit; no delete, no landing/site by default)
        $managerRole->assignPermissions(array_column($staffPermissions, 'id'));

        // موظف ومدير فرع (بوابة ذاتية): لوحة رئيسية، ملفات/مهام/عملاء المعيّن لهم فقط،
        // إنشاء/عرض طلبات: إذن + إجازة قصيرة + سلف + إجازة؛ حضور/انصراف ذاتي فقط.
        // بدون أي .create على CRM؛ بدون تقارير شاملة ولا QR ولا لوحة HR العامة (hr.dashboard.view).
        $employeePortalSlugs = [
            'dashboard.view',
            'notifications.view',
            'calendar.view',
            'clients.view',
            'work.projects.view',
            'work.roadmap.view',
            'work.tasks.view',
            'work.contracts.view',
            'tickets.view',
            'assets.main.view',
            'hr.permission_requests.view',
            'hr.short_leave.view',
            'hr.salary_advance.view',
            'hr.leaves.view',
            'hr.leaves.create',
            'hr.attendance.view',
            'hr.attendance.checkin',
        ];
        $employeePermissions = array_filter(
            $permissions,
            static fn ($key) => in_array($key, $employeePortalSlugs, true),
            ARRAY_FILTER_USE_KEY
        );
        $employeeRole->assignPermissions(array_column($employeePermissions, 'id'));

        $branchManagerPortalSlugs = array_merge($employeePortalSlugs, [
            'clients.view',
            'hr.employees.view',
            'branches.view',
            'branches.edit',
        ]);
        $branchManagerPermissions = array_filter(
            $permissions,
            static fn ($key) => in_array($key, $branchManagerPortalSlugs, true),
            ARRAY_FILTER_USE_KEY
        );
        $branchManagerRole->assignPermissions(array_column($branchManagerPermissions, 'id'));

        // Assign client permissions: لوحة التحكم، الإشعارات، ملفاته، العقود، الفواتير، التقويم، التقارير، الشكاوي
        $clientPermissions = array_filter($permissions, function ($key) {
            return $key === 'dashboard.view'
                || $key === 'notifications.view'
                || $key === 'clients.view'
                || (str_starts_with($key, 'work.projects.') && str_ends_with($key, '.view'))
                || $key === 'work.roadmap.view'
                || $key === 'work.tasks.view'
                || $key === 'work.contracts.view'
                || $key === 'finance.invoices.view'
                || $key === 'finance.invoices.export'
                || $key === 'finance.government_invoices.view'
                || $key === 'finance.reconciliations.view'
                || $key === 'finance.client_files.view'
                || $key === 'financial_records.view'
                || $key === 'calendar.view'
                || $key === 'reports.view'
                || $key === 'tickets.view'
                || $key === 'tickets.export';
        }, ARRAY_FILTER_USE_KEY);
        $clientRole->assignPermissions(array_column($clientPermissions, 'id'));

        // Assign partner permissions (similar to staff but limited)
        $partnerRole->assignPermissions(array_column(array_diff_key($staffPermissions, ['hr.reports.view' => 1]), 'id'));

        // المشرف: يستقبل العملاء المحتملين ويؤهلهم فقط (التأهيل والأنشطة ضمن clients.edit)
        $moderatorRole = Role::updateOrCreate(
            ['slug' => 'moderator'],
            [
                'name' => 'Moderator',
                'name_ar' => 'مشرف العملاء المحتملين',
                'description' => 'Receives and qualifies leads only.',
                'description_ar' => 'يستقبل العملاء المحتملين ويؤهلهم فقط.',
                'is_system' => false,
                'is_active' => true,
            ]
        );
        $moderatorRole->assignPermissions(array_column(array_intersect_key($permissions, array_flip([
            'dashboard.view', 'notifications.view', 'clients.view', 'clients.create', 'clients.edit',
        ])), 'id'));

        // المبيعات: يتابع العملاء المسندين إليه فقط
        $salesRole = Role::updateOrCreate(
            ['slug' => 'sales'],
            [
                'name' => 'Sales',
                'name_ar' => 'مبيعات',
                'description' => 'Follows up assigned clients only.',
                'description_ar' => 'يتابع العملاء المسندين إليه فقط.',
                'is_system' => false,
                'is_active' => true,
            ]
        );
        $salesRole->assignPermissions(array_column(array_intersect_key($permissions, array_flip([
            'dashboard.view', 'notifications.view', 'leads.view', 'clients.edit',
        ])), 'id'));

        // أدوار رحلة العميل: مهندس الموقع والمكتب الفني والمحاسب
        $workflowRoles = [
            'site_engineer' => ['Site Engineer', 'مهندس موقع', ['dashboard.view', 'notifications.view', 'clients.view', 'clients.edit']],
            'owner_secretary' => ['Owner Secretary', 'سكرتيرة المالك', ['dashboard.view', 'notifications.view', 'clients.view']],
            'designer_2d' => ['2D Designer', 'مصمم 2D', ['dashboard.view', 'notifications.view', 'clients.view']],
            'designer_3d' => ['3D Designer', 'مصمم 3D', ['dashboard.view', 'notifications.view', 'clients.view']],
            'technical_office' => ['Technical Office', 'مكتب فني', ['dashboard.view', 'notifications.view', 'clients.view', 'clients.edit', 'workflow.materials.manage', 'workflow.materials.view', 'workflow.materials.add', 'workflow.materials.export', 'workflow.materials.import', 'workflow.materials.complete']],
            'accountant' => ['Accountant', 'محاسب', ['dashboard.view', 'notifications.view', 'clients.view',
                'finance.price_quotes.view', 'finance.price_quotes.create', 'finance.price_quotes.edit', 'finance.price_quotes.delete',
                'work.contracts.view', 'work.contracts.create', 'work.contracts.edit', 'work.contracts.delete',
                'clients.boq.view', 'clients.boq.edit']],
        ];
        $workflowRoleModels = [];
        foreach ($workflowRoles as $slug => [$name, $nameAr, $slugs]) {
            $workflowRoleModels[$slug] = Role::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'name_ar' => $nameAr, 'is_system' => false, 'is_active' => true,
            ]);
            if ($workflowRoleModels[$slug]->wasRecentlyCreated) {
                $workflowRoleModels[$slug]->assignPermissions(array_column(array_intersect_key($permissions, array_flip($slugs)), 'id'));
            }
        }

        // Sync all users to user_role based on users.role column (so hasPermission works)
        $roleBySlug = [
            'superadmin' => $superadminRole,
            'admin' => $adminRole,
            'manager' => $managerRole,
            'branch_manager' => $branchManagerRole,
            'staff' => $staffRole,
            'employee' => $employeeRole,
            'client' => $clientRole,
            'partner' => $partnerRole,
            'moderator' => $moderatorRole,
            'sales' => $salesRole,
        ] + $workflowRoleModels;
        foreach (User::all() as $user) {
            $roleSlug = $user->role;
            if ($roleSlug && isset($roleBySlug[$roleSlug])) {
                $role = $roleBySlug[$roleSlug];
                if (! $user->roles()->where('roles.id', $role->id)->exists()) {
                    $user->assignRole($role->id);
                }
            }
        }
        Cache::forget('app_permission_slugs');
        (require database_path('migrations/2026_12_17_120000_add_client_history_permission.php'))->up();
        (require database_path('migrations/2026_12_17_130000_add_potential_clients_permission.php'))->up();
        (require database_path('migrations/2026_12_20_150000_role_restrictions_to_permissions.php'))->up();
        (require database_path('migrations/2026_12_21_100000_add_client_stage_permissions.php'))->up();
    }
}
