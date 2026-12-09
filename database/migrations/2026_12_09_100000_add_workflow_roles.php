<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** يضيف أدوار رحلة العميل للتثبيتات القائمة؛ التثبيت الجديد يحصل عليها من RolesAndPermissionsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        // يضمن وجود صفوف صلاحيات workflow.* قبل ربطها بالأدوار (upsert فقط).
        PermissionRegistryService::syncDefinitionsToPermissions();

        $roles = [
            'site_engineer' => ['Site Engineer', 'مهندس موقع', ['dashboard.view', 'notifications.view', 'clients.view', 'clients.edit']],
            'technical_office' => ['Technical Office', 'مكتب فني', ['dashboard.view', 'notifications.view', 'clients.view', 'clients.edit', 'workflow.materials.manage']],
            'accountant' => ['Accountant', 'محاسب', ['dashboard.view', 'notifications.view', 'clients.view',
                'finance.price_quotes.view', 'finance.price_quotes.create', 'finance.price_quotes.edit', 'finance.price_quotes.delete',
                'work.contracts.view', 'work.contracts.create', 'work.contracts.edit', 'work.contracts.delete']],
        ];

        foreach ($roles as $slug => [$name, $nameAr, $slugs]) {
            $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $role = Role::withTrashed()->firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'name_ar' => $nameAr,
                'is_system' => false,
                'is_active' => true,
            ]);
            // صلاحيات عند الإنشاء فقط: لا نمس دوراً موجوداً (مثل accountant).
            if ($role->wasRecentlyCreated) {
                $role->permissions()->attach($ids);
            }
        }
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نحذف الأدوار: قد تكون مسنداً لمستخدمين.
    }
};
