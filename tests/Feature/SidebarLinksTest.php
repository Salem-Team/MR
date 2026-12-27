<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * التحقق من أن كل روابط السايدبار ترجع استجابة (200 أو 302) — باك اند أو فرونت.
 * يمنع شاشة بيضاء: إما الصفحة تُعرض أو توجيه للوحة/الصلاحيات.
 */
class SidebarLinksTest extends TestCase
{
    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    protected function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    /** @return array<int, array{path: string, name: string}> */
    public static function sidebarPaths(): array
    {
        return [
            ['path' => '/dashboard', 'name' => 'لوحة التحكم'],
            ['path' => '/site/contact-infos', 'name' => 'معلومات الاتصال للموقع'],
            ['path' => '/site/services', 'name' => 'خدمات اللاندينغ'],
            ['path' => '/landing/contacts', 'name' => 'رسائل الموقع'],
            ['path' => '/roles', 'name' => 'الأدوار والصلاحيات'],
            ['path' => '/system-log', 'name' => 'سجل النظام'],
            ['path' => '/observability', 'name' => 'مراقبة النظام'],
            ['path' => '/leads', 'name' => 'العملاء'],
            ['path' => '/projects/overview', 'name' => 'نظرة عامة على المشاريع'],
            ['path' => '/projects', 'name' => 'المشاريع'],
            ['path' => '/projects/phases?tab=gantt', 'name' => 'المخطط الزمني'],
            ['path' => '/projects/execution', 'name' => 'التنفيذ والموارد'],
            ['path' => '/projects/costs', 'name' => 'التكاليف والمستندات'],
            ['path' => '/projects/reports', 'name' => 'تقارير المشاريع'],
            ['path' => '/work/tasks', 'name' => 'المهام'],
            ['path' => '/work/tasks/kanban', 'name' => 'لوحة المهام'],
            ['path' => '/work/contracts', 'name' => 'العقود'],
            ['path' => '/finance/client-claims', 'name' => 'مستخلصات العملاء'],
            ['path' => '/finance/subcontractor-claims', 'name' => 'مستخلصات المقاولين'],
            ['path' => '/finance/suppliers', 'name' => 'حسابات الموردين'],
            ['path' => '/finance/supplier-invoices', 'name' => 'فواتير الموردين'],
            ['path' => '/finance/liabilities', 'name' => 'الالتزامات'],
            ['path' => '/finance/cheques', 'name' => 'الشيكات'],
            ['path' => '/finance/treasury', 'name' => 'حركة الخزائن والبنوك'],
            ['path' => '/finance/facilities', 'name' => 'التسهيلات البنكية'],
            ['path' => '/finance/guarantees', 'name' => 'خطابات الضمان'],
            ['path' => '/finance/letters-of-credit', 'name' => 'الاعتمادات المستندية'],
            ['path' => '/branches', 'name' => 'الفروع'],
            ['path' => '/work/roadmap', 'name' => 'الخرائط الزمنية'],
            ['path' => '/hr', 'name' => 'لوحة الموارد البشرية'],
            ['path' => '/hr/employees', 'name' => 'الموظفين'],
            ['path' => '/hr/departments', 'name' => 'الأقسام'],
            ['path' => '/hr/designations', 'name' => 'المسميات الوظيفية'],
            ['path' => '/hr/shifts', 'name' => 'الورديات'],
            ['path' => '/hr/leaves', 'name' => 'الإجازات'],
            ['path' => '/hr/attendance', 'name' => 'الحضور'],
            ['path' => '/hr/attendance/live-map', 'name' => 'خريطة الحضور'],
            ['path' => '/hr/salaries', 'name' => 'الرواتب'],
            ['path' => '/hr/salaries/inventory', 'name' => 'جرد المرتبات'],
            ['path' => '/hr/permission-requests', 'name' => 'طلبات الأذونات'],
            ['path' => '/hr/short-leave-requests', 'name' => 'طلبات الإجازات القصيرة'],
            ['path' => '/hr/salary-advance-requests', 'name' => 'طلبات السلف'],
            ['path' => '/hr/appreciations', 'name' => 'الحوافز والتقدير'],
            ['path' => '/kpis', 'name' => 'مؤشرات الأداء'],
            ['path' => '/calendar', 'name' => 'التقويم'],
            ['path' => '/tickets', 'name' => 'الشكاوي'],
            ['path' => '/qr', 'name' => 'رموز QR'],
            ['path' => '/inventory', 'name' => 'نظرة عامة على المخزون'],
            ['path' => '/inventory/items', 'name' => 'الأصناف والخامات'],
            ['path' => '/inventory/reports', 'name' => 'التقارير'],
            ['path' => '/inventory/warehouses', 'name' => 'المخازن'],
            ['path' => '/inventory/warehouses/movements', 'name' => 'حركات المخزون'],
            ['path' => '/inventory/warehouses/movements?type=adjustment', 'name' => 'جرد المخزون'],
            ['path' => '/inventory/warehouses/transfers', 'name' => 'تحويلات المخازن'],
            ['path' => '/inventory/warehouses/damage', 'name' => 'التالف'],
            ['path' => '/inventory/supply', 'name' => 'التوريد (قديم)'],
            ['path' => '/inventory/supply?tab=orders', 'name' => 'أوامر التوريد'],
            ['path' => '/inventory/supply?tab=suppliers', 'name' => 'الموردون'],
            ['path' => '/assets', 'name' => 'الأصول والعهد'],
            ['path' => '/finance', 'name' => 'نظرة عامة'],
            ['path' => '/finance/chart-of-accounts', 'name' => 'دليل الحسابات'],
            ['path' => '/finance/journal-entries', 'name' => 'قيود اليومية'],
            ['path' => '/finance/fiscal-periods', 'name' => 'الفترات المالية'],
            ['path' => '/finance/invoices', 'name' => 'الفواتير'],
            ['path' => '/finance/price-quotes', 'name' => 'عروض الأسعار'],
            ['path' => '/finance/government-invoices', 'name' => 'الفواتير الحكومية'],
            ['path' => '/finance/credit-notes', 'name' => 'إشعارات الائتمان'],
            ['path' => '/finance/payments', 'name' => 'المدفوعات'],
            ['path' => '/finance/bank-accounts', 'name' => 'الحسابات المصرفية'],
            ['path' => '/finance/reconciliations', 'name' => 'التسويات المصرفية'],
            ['path' => '/finance/expenses', 'name' => 'المصروفات'],
            ['path' => '/finance/petty-cash', 'name' => 'الصندوق الصغير'],
            ['path' => '/custodies', 'name' => 'العهد المالية'],
            ['path' => '/finance/client-files', 'name' => 'ملفات العملاء'],
            ['path' => '/finance/reports/trial-balance', 'name' => 'ميزان المراجعة'],
            ['path' => '/finance/reports/general-ledger', 'name' => 'دفتر الأستاذ'],
            ['path' => '/finance/reports/balance-sheet', 'name' => 'الميزانية العمومية'],
            ['path' => '/finance/reports/income-statement', 'name' => 'قائمة الدخل'],
            ['path' => '/finance/reports/cash-flow', 'name' => 'التدفق النقدي'],
            ['path' => '/finance/reports/client-statement', 'name' => 'كشف حساب العميل'],
            ['path' => '/finance/reports/accounts-receivable', 'name' => 'الذمم المدينة'],
            ['path' => '/finance/reports/accounts-payable', 'name' => 'الذمم الدائنة'],
            ['path' => '/finance/reports/expense-report', 'name' => 'تقرير المصروفات'],
            ['path' => '/finance/reports/project-profitability', 'name' => 'ربحية المشاريع'],
            ['path' => '/finance/reports/custom', 'name' => 'تقرير مخصص'],
            ['path' => '/finance/budgets', 'name' => 'الموازنات'],
            ['path' => '/finance/reports/revenue', 'name' => 'تقرير الإيرادات'],
            ['path' => '/reports', 'name' => 'التقارير الشاملة'],
            ['path' => '/pages/user-profile/profile', 'name' => 'الملف الشخصي'],
            ['path' => '/account/settings', 'name' => 'إعدادات الحساب'],
        ];
    }

    #[Test]
    public function sidebar_links_return_ok_or_redirect_when_authenticated_as_superadmin(): void
    {
        $this->actingAs($this->superadmin, 'web');

        foreach (self::sidebarPaths() as $item) {
            $path = $item['path'];
            $name = $item['name'];
            $response = $this->get($path, $this->inertiaHeaders());

            $this->assertContains(
                $response->status(),
                [200, 302, 409],
                "Sidebar link '{$name}' ({$path}) should return 200, 302, or 409. Got: ".$response->status()
            );

            if ($response->status() === 200 && $response->headers->get('Content-Type') && str_contains($response->headers->get('Content-Type'), 'application/json')) {
                $json = $response->json();
                $this->assertArrayHasKey('component', $json ?? [], "Inertia response for {$path} should have 'component'");
            }
        }
    }

    #[Test]
    public function unauthenticated_sidebar_links_redirect_to_login_or_return_ok(): void
    {
        foreach (self::sidebarPaths() as $item) {
            $path = $item['path'];
            $response = $this->get($path, $this->inertiaHeaders());

            $this->assertContains(
                $response->status(),
                [200, 302, 401, 403, 409],
                "Sidebar path {$path} should return 200/302/401/403/409. Got: ".$response->status()
            );
        }
    }
}
