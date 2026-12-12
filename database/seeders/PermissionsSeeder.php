<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Define all modules and their resources with permissions
        $modules = [
            // HR Module - الموارد البشرية
            'hr' => [
                'dashboard' => ['view'],
                'employees' => ['view', 'create', 'edit', 'delete', 'export'],
                'departments' => ['view', 'create', 'edit', 'delete', 'export'],
                'designations' => ['view', 'create', 'edit', 'delete', 'export'],
                'shifts' => ['view', 'create', 'edit', 'delete', 'export'],
                'attendance' => ['view', 'create', 'edit', 'delete', 'export', 'approve'],
                'leaves' => ['view', 'create', 'edit', 'delete', 'export', 'approve'],
                'salaries' => ['view', 'create', 'edit', 'delete', 'export', 'approve', 'view_all'],
                'appreciations' => ['view', 'create', 'edit', 'delete'],
                'performance' => ['view', 'create', 'edit', 'delete'],
                'permission_requests' => ['view', 'create', 'edit', 'delete', 'approve'],
                'short_leaves' => ['view', 'create', 'edit', 'delete', 'approve'],
                'salary_advances' => ['view', 'create', 'edit', 'delete', 'approve'],
                'kpis' => ['view', 'create', 'edit', 'delete'],
                'reports' => ['view', 'export'],
            ],

            // Work Module - إدارة الملفات والعمل
            'work' => [
                'projects' => ['view', 'create', 'edit', 'delete', 'export'],
                'tasks' => ['view', 'create', 'edit', 'delete', 'export'],
                'subtasks' => ['view', 'create', 'edit', 'delete'],
                'contracts' => ['view', 'create', 'edit', 'delete', 'export'],
                'timesheets' => ['view', 'create', 'edit', 'delete', 'export', 'approve'],
                'roadmaps' => ['view', 'create', 'edit', 'delete'],
            ],

            // Finance Module - المالية
            'finance' => [
                'accounts' => ['view', 'create', 'edit', 'delete', 'export'],
                'journal_entries' => ['view', 'create', 'edit', 'delete', 'export'],
                'invoices' => ['view', 'create', 'edit', 'delete', 'export'],
                'payments' => ['view', 'create', 'edit', 'delete', 'export'],
                'expenses' => ['view', 'create', 'edit', 'delete', 'export'],
                'bank_accounts' => ['view', 'create', 'edit', 'delete'],
                'fiscal_periods' => ['view', 'create', 'edit', 'delete', 'close'],
                'petty_cash' => ['view', 'create', 'edit', 'delete', 'approve'],
                'credit_notes' => ['view', 'create', 'edit', 'delete'],
                'estimates' => ['view', 'create', 'edit', 'delete'],
                'proposals' => ['view', 'create', 'edit', 'delete'],
                'price_quotes' => ['view', 'create', 'edit', 'delete'],
                'government_invoices' => ['view', 'create', 'edit', 'delete'],
                'reconciliations' => ['view', 'create', 'edit', 'delete'],
                'custodies' => ['view', 'create', 'edit', 'delete', 'approve'],
                'reports' => ['view', 'export'],
            ],

            // Clients Module - العملاء
            'clients' => [
                'clients' => ['view', 'create', 'edit', 'delete', 'export'],
            ],

            // Inventory Module (legacy - kept for backward compat)
            'inventory' => [
                'items' => ['view', 'create', 'edit', 'delete', 'export'],
                'assets' => ['view', 'create', 'edit', 'delete', 'export'],
                'transactions' => ['view', 'create', 'edit', 'delete'],
                'categories' => ['view', 'create', 'edit', 'delete'],
            ],

            // Warehouses Module - المخازن
            'warehouses' => [
                'main' => ['view', 'create', 'edit', 'delete'],
                'items' => ['view', 'create', 'edit', 'delete'],
                'movements' => ['view', 'create'],
                'transfers' => ['view', 'create'],
                'damage' => ['view', 'create', 'approve'],
                'count' => ['view'],
                'suppliers' => ['view', 'create', 'edit', 'delete'],
                'supply_orders' => ['view', 'edit', 'delete'],
                'reports' => ['view', 'export'],
            ],

            // Assets Module - الأصول (standalone)
            'assets' => [
                'main' => ['view', 'create', 'edit', 'delete', 'assign'],
            ],

            // Transport Module - النقل
            'transport' => [
                'vehicles' => ['view', 'create', 'edit', 'delete', 'export'],
                'trips' => ['view', 'create', 'edit', 'delete', 'export'],
            ],

            // Calendar Module - التقويم
            'calendar' => [
                'events' => ['view', 'create', 'edit', 'delete'],
            ],

            // Tickets Module - التذاكر
            'tickets' => [
                'tickets' => ['view', 'create', 'edit', 'delete', 'assign', 'resolve'],
            ],

            // QR Module - QR Codes
            'qr' => [
                'codes' => ['view', 'create', 'edit', 'delete'],
            ],

            // Branches Module - الفروع
            'branches' => [
                'branches' => ['view', 'create', 'edit', 'delete', 'export'],
            ],

            // Settings Module - الإعدادات
            'settings' => [
                'general' => ['view', 'edit'],
                'roles' => ['view', 'create', 'edit', 'delete'],
                'permissions' => ['view', 'create', 'edit', 'delete'],
                'users' => ['view', 'create', 'edit', 'delete'],
                'system' => ['view', 'edit'],
            ],

            // Reports Module - التقارير
            'reports' => [
                'financial' => ['view', 'export'],
                'hr' => ['view', 'export'],
                'work' => ['view', 'export'],
                'custom' => ['view', 'create', 'edit', 'delete'],
            ],

            // Purchases Module - المشتريات
            'purchases' => [
                'orders' => ['view', 'create', 'edit', 'delete', 'approve'],
                'suppliers' => ['view', 'create', 'edit', 'delete'],
            ],

            // Suppliers Module - الموردين
            'suppliers' => [
                'suppliers' => ['view', 'create', 'edit', 'delete', 'export'],
            ],
        ];

        // Action labels in Arabic
        $actionLabels = [
            'view' => 'عرض',
            'create' => 'إضافة',
            'edit' => 'تعديل',
            'delete' => 'حذف',
            'export' => 'تصدير',
            'approve' => 'اعتماد',
            'view_all' => 'عرض الكل',
            'close' => 'إغلاق',
            'assign' => 'تعيين',
            'resolve' => 'حل',
        ];

        // Module labels in Arabic
        $moduleLabels = [
            'hr' => 'الموارد البشرية',
            'work' => 'إدارة المشاريع',
            'finance' => 'المالية',
            'clients' => 'العملاء',
            'inventory' => 'المخزون',
            'warehouses' => 'المخازن',
            'assets' => 'الأصول',
            'transport' => 'النقل',
            'calendar' => 'التقويم',
            'tickets' => 'التذاكر',
            'qr' => 'QR Codes',
            'branches' => 'الفروع',
            'settings' => 'الإعدادات',
            'reports' => 'التقارير',
            'purchases' => 'المشتريات',
            'suppliers' => 'الموردين',
        ];

        // Resource labels in Arabic
        $resourceLabels = [
            // HR
            'dashboard' => 'الرئيسية',
            'employees' => 'الموظفين',
            'departments' => 'الأقسام',
            'designations' => 'المسميات الوظيفية',
            'shifts' => 'الورديات',
            'attendance' => 'الحضور والانصراف',
            'leaves' => 'الإجازات',
            'salaries' => 'الرواتب',
            'appreciations' => 'التقديرات',
            'performance' => 'الأداء',
            'permission_requests' => 'طلبات الاستئذان',
            'short_leaves' => 'الأجازات القصيرة',
            'salary_advances' => 'السلف',
            'kpis' => 'مؤشرات الأداء',
            'reports' => 'التقارير',

            // Work
            'projects' => 'المشاريع',
            'tasks' => 'المهام',
            'subtasks' => 'المهام الفرعية',
            'contracts' => 'العقود',
            'timesheets' => 'جداول الدوام',
            'roadmaps' => 'خارطة الطريق',

            // Finance
            'accounts' => 'حسابات الأستاذ',
            'journal_entries' => 'قيود اليومية',
            'invoices' => 'الفواتير',
            'payments' => 'المدفوعات',
            'expenses' => 'المصروفات',
            'bank_accounts' => 'الحسابات البنكية',
            'fiscal_periods' => 'الفترات المالية',
            'petty_cash' => 'الصندوق',
            'credit_notes' => 'إشعارات الدائن',
            'estimates' => 'التقديرات',
            'proposals' => 'العروض',
            'price_quotes' => 'عروض الأسعار',
            'government_invoices' => 'فواتير حكومية',
            'reconciliations' => 'التسويات',
            'custodies' => 'العهد',

            // Inventory
            'items' => 'المنتجات',
            'assets' => 'الأصول',
            'transactions' => 'الحركات',
            'categories' => 'الفئات',

            // Warehouses
            'main' => 'الرئيسي',
            'movements' => 'حركة المخزون',
            'transfers' => 'التحويلات',
            'damage' => 'التالف',
            'count' => 'الجرد',
            'supply_orders' => 'أوامر التوريد',

            // Transport
            'vehicles' => 'المركبات',
            'trips' => 'الرحلات',

            // Calendar
            'events' => 'الأحداث',

            // Tickets
            'tickets' => 'التذاكر',

            // QR
            'codes' => 'الرموز',

            // Branches
            'branches' => 'الفروع',

            // Settings
            'general' => 'عام',
            'roles' => 'الأدوار',
            'permissions' => 'الصلاحيات',
            'users' => 'المستخدمين',
            'system' => 'النظام',

            // Clients
            'clients' => 'العملاء',

            // Purchases
            'orders' => 'أوامر الشراء',
            'suppliers' => 'الموردين',
        ];

        $count = 0;

        foreach ($modules as $module => $resources) {
            foreach ($resources as $resource => $actions) {
                foreach ($actions as $action) {
                    $slug = "{$module}.{$resource}.{$action}";

                    // Build names
                    $resourceName = $resourceLabels[$resource] ?? $resource;
                    $actionName = $actionLabels[$action] ?? $action;
                    $moduleName = $moduleLabels[$module] ?? $module;

                    $name = ucfirst($action).' '.$resourceName;
                    $nameAr = $actionName.' '.$resourceName;

                    Permission::firstOrCreate(
                        ['slug' => $slug],
                        [
                            'name' => $name,
                            'name_ar' => $nameAr,
                            'module' => $module,
                            'description' => "Permission to {$action} {$resource} in {$module} module",
                            'description_ar' => "صلاحية {$actionName} {$resourceName} في قسم {$moduleName}",
                            'is_active' => true,
                        ]
                    );
                    $count++;
                }
            }
        }

        $this->command->info("✅ Created/Updated {$count} permissions successfully!");

        // Display summary
        $this->command->info("\n📊 Permissions Summary:");
        foreach ($modules as $module => $resources) {
            $totalPerms = collect($resources)->flatten()->count();
            $this->command->info("  - {$module}: {$totalPerms} permissions");
        }
    }
}
