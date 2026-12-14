<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبار شامل لجميع نقاط النهاية (GET) في الويب.
 * يتم الدخول كمستخدم superadmin وطلب كل مسار والتحقق من عدم وجود 500.
 */
class AllWebEndpointsTest extends TestCase
{
    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin user must exist after seeding');
    }

    /** @return array<string, array{route: string, params?: array}> */
    public static function getOnlyRoutesWithoutParameters(): array
    {
        $list = [
            'dashboard' => ['route' => 'dashboard'],
            'notifications.index' => ['route' => 'notifications.index'],
            'notifications.history' => ['route' => 'notifications.history'],
            'roles.index' => ['route' => 'roles.index'],
            'roles.dashboard' => ['route' => 'roles.dashboard'],
            'roles.create' => ['route' => 'roles.create'],
            'permissions.index' => ['route' => 'permissions.index'],
            'permissions.matrix' => ['route' => 'permissions.matrix'],
            'audit-logs.index' => ['route' => 'audit-logs.index'],
            'clients.index' => ['route' => 'clients.index'],
            'clients.create' => ['route' => 'clients.create'],
            'clients.export' => ['route' => 'clients.export'],
            'clients.import.template' => ['route' => 'clients.import.template'],
            'work.contracts.index' => ['route' => 'work.contracts.index'],
            'work.contracts.create' => ['route' => 'work.contracts.create'],
            'work.contracts.export' => ['route' => 'work.contracts.export'],
            'work.projects.index' => ['route' => 'work.projects.index'],
            'work.projects.create' => ['route' => 'work.projects.create'],
            'work.projects.export' => ['route' => 'work.projects.export'],
            'work.tasks.index' => ['route' => 'work.tasks.index'],
            'work.tasks.create' => ['route' => 'work.tasks.create'],
            'work.tasks.export' => ['route' => 'work.tasks.export'],
            'work.timesheet.index' => ['route' => 'work.timesheet.index'],
            'work.timesheet.create' => ['route' => 'work.timesheet.create'],
            'work.timesheet.export' => ['route' => 'work.timesheet.export'],
            'work.roadmap.index' => ['route' => 'work.roadmap.index'],
            'work.roadmap.create' => ['route' => 'work.roadmap.create'],
            'hr.index' => ['route' => 'hr.index'],
            'hr.employees.index' => ['route' => 'hr.employees.index'],
            'hr.employees.create' => ['route' => 'hr.employees.create'],
            'hr.departments.index' => ['route' => 'hr.departments.index'],
            'hr.departments.create' => ['route' => 'hr.departments.create'],
            'hr.designations.index' => ['route' => 'hr.designations.index'],
            'hr.designations.create' => ['route' => 'hr.designations.create'],
            'hr.shifts.index' => ['route' => 'hr.shifts.index'],
            'hr.shifts.create' => ['route' => 'hr.shifts.create'],
            'hr.leaves.index' => ['route' => 'hr.leaves.index'],
            'hr.leaves.create' => ['route' => 'hr.leaves.create'],
            'hr.attendance.index' => ['route' => 'hr.attendance.index'],
            'hr.attendance.create' => ['route' => 'hr.attendance.create'],
            'finance.index' => ['route' => 'finance.index'],
            'finance.chart-of-accounts.index' => ['route' => 'finance.chart-of-accounts.index'],
            'finance.chart-of-accounts.create' => ['route' => 'finance.chart-of-accounts.create'],
            'finance.journal-entries.index' => ['route' => 'finance.journal-entries.index'],
            'finance.journal-entries.create' => ['route' => 'finance.journal-entries.create'],
            'finance.invoices.index' => ['route' => 'finance.invoices.index'],
            'finance.invoices.create' => ['route' => 'finance.invoices.create'],
            'finance.payments.index' => ['route' => 'finance.payments.index'],
            'finance.payments.create' => ['route' => 'finance.payments.create'],
            'finance.expenses.index' => ['route' => 'finance.expenses.index'],
            'finance.expenses.create' => ['route' => 'finance.expenses.create'],
            'finance.bank-accounts.index' => ['route' => 'finance.bank-accounts.index'],
            'finance.bank-accounts.create' => ['route' => 'finance.bank-accounts.create'],
            'finance.client-files.index' => ['route' => 'finance.client-files.index'],
            'finance.client-files.create' => ['route' => 'finance.client-files.create'],
            'finance.reconciliations.index' => ['route' => 'finance.reconciliations.index'],
            'finance.reconciliations.create' => ['route' => 'finance.reconciliations.create'],
            'finance.credit-notes.index' => ['route' => 'finance.credit-notes.index'],
            'finance.credit-notes.create' => ['route' => 'finance.credit-notes.create'],
            'finance.price-quotes.index' => ['route' => 'finance.price-quotes.index'],
            'finance.price-quotes.create' => ['route' => 'finance.price-quotes.create'],
            'finance.estimates.index' => ['route' => 'finance.estimates.index'],
            'finance.estimates.create' => ['route' => 'finance.estimates.create'],
            'finance.proposals.index' => ['route' => 'finance.proposals.index'],
            'finance.proposals.create' => ['route' => 'finance.proposals.create'],
            'finance.government-invoices.index' => ['route' => 'finance.government-invoices.index'],
            'finance.government-invoices.create' => ['route' => 'finance.government-invoices.create'],
            'finance.petty-cash.index' => ['route' => 'finance.petty-cash.index'],
            'finance.petty-cash.create' => ['route' => 'finance.petty-cash.create'],
            'finance.fiscal-periods.index' => ['route' => 'finance.fiscal-periods.index'],
            'finance.fiscal-periods.create' => ['route' => 'finance.fiscal-periods.create'],
            'finance.reports.trial-balance' => ['route' => 'finance.reports.trial-balance'],
            'finance.reports.general-ledger' => ['route' => 'finance.reports.general-ledger'],
            'finance.reports.balance-sheet' => ['route' => 'finance.reports.balance-sheet'],
            'finance.reports.income-statement' => ['route' => 'finance.reports.income-statement'],
            'finance.reports.cash-flow' => ['route' => 'finance.reports.cash-flow'],
            'finance.reports.client-statement' => ['route' => 'finance.reports.client-statement'],
            'finance.reports.accounts-receivable' => ['route' => 'finance.reports.accounts-receivable'],
            'finance.reports.accounts-payable' => ['route' => 'finance.reports.accounts-payable'],
            'finance.reports.expense-report' => ['route' => 'finance.reports.expense-report'],
            'finance.reports.project-profitability' => ['route' => 'finance.reports.project-profitability'],
            'finance.reports.custom' => ['route' => 'finance.reports.custom'],
            'calendar.index' => ['route' => 'calendar.index'],
            'reports.index' => ['route' => 'reports.index'],
            'reports.hr.employee-summary' => ['route' => 'reports.hr.employee-summary'],
            'reports.hr.salary' => ['route' => 'reports.hr.salary'],
            'reports.hr.attendance' => ['route' => 'reports.hr.attendance'],
            'reports.hr.leaves' => ['route' => 'reports.hr.leaves'],
            'reports.projects.performance' => ['route' => 'reports.projects.performance'],
            'reports.projects.tasks' => ['route' => 'reports.projects.tasks'],
            'reports.inventory.summary' => ['route' => 'reports.inventory.summary'],
            'reports.branches.performance' => ['route' => 'reports.branches.performance'],
            'reports.custodies.report' => ['route' => 'reports.custodies.report'],
            'reports.custodies.export' => ['route' => 'reports.custodies.export'],
            'reports.finance.trial-balance' => ['route' => 'reports.finance.trial-balance'],
            'tickets.index' => ['route' => 'tickets.index'],
            'tickets.create' => ['route' => 'tickets.create'],
            'tickets.export' => ['route' => 'tickets.export'],
            'qr.index' => ['route' => 'qr.index'],
            'qr.create' => ['route' => 'qr.create'],
            'qr.statistics' => ['route' => 'qr.statistics'],
            'inventory.index' => ['route' => 'inventory.index'],
            'inventory.items.create' => ['route' => 'inventory.items.create'],
            'inventory.assets.create' => ['route' => 'inventory.assets.create'],
            'kpis.index' => ['route' => 'kpis.index'],
            'kpis.create' => ['route' => 'kpis.create'],
            'branches.index' => ['route' => 'branches.index'],
            'branches.create' => ['route' => 'branches.create'],
            'branches.export' => ['route' => 'branches.export'],
            'custodies.index' => ['route' => 'custodies.index'],
            'custodies.create' => ['route' => 'custodies.create'],
            'unauthorized' => ['route' => 'unauthorized', 'params' => ['intended' => '/dashboard']],
        ];

        return $list;
    }

    #[Test]
    public function all_get_only_routes_respond_without_500(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $allowedStatuses = [200, 302, 404, 409];
        $failed = [];

        foreach (self::getOnlyRoutesWithoutParameters() as $label => $config) {
            $routeName = $config['route'];
            if (! Route::has($routeName)) {
                continue;
            }
            $params = $config['params'] ?? [];
            try {
                // إعادة ربط الجلسة لكل طلب — سلسلة طويلة من GET مع Inertia/JSON كانت تُفضي إلى 401 على جزء من المسارات.
                $this->actingAs($this->superadmin, 'web');
                $url = route($routeName, $params);
                $response = $this->get($url, [
                    'X-Inertia' => 'true',
                    'X-Inertia-Version' => 'test',
                    'Accept' => 'application/json',
                ]);
                $status = $response->status();
                if (! in_array($status, $allowedStatuses, true)) {
                    $failed[] = "{$label} ({$routeName}): got {$status}";
                }
            } catch (\Throwable $e) {
                $failed[] = "{$label} ({$routeName}): ".$e->getMessage();
            }
        }

        $this->assertEmpty($failed, "Routes that did not return 200/302/404/409:\n".implode("\n", $failed));
    }

    #[Test]
    public function user_show_endpoint_responds(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $userId = $this->superadmin->id;
        $response = $this->get(route('user.show', ['id' => $userId]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($response->status(), [200, 302, 404, 409]);
    }

    #[Test]
    public function user_access_edit_endpoint_responds(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $response = $this->get(route('user-access.edit', ['user' => $this->superadmin->id]), [
            'Accept' => 'application/json',
        ]);
        $this->assertContains($response->status(), [200, 302, 403, 404]);
    }

    #[Test]
    public function roles_show_and_edit_respond_with_valid_role(): void
    {
        $role = Role::first();
        if (! $role) {
            $this->markTestSkipped('No role in database');
        }
        $this->actingAs($this->superadmin, 'web');

        $responseShow = $this->get(route('roles.show', ['role' => $role->id]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($responseShow->status(), [200, 302, 404, 409]);

        $responseEdit = $this->get(route('roles.edit', ['role' => $role->id]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($responseEdit->status(), [200, 302, 404, 409]);
    }

    /**
     * التأكد أن صفحة الدخول لا تحمّل أصولاً من 5173 (تفادي 504 Outdated Optimize Dep).
     * عند VITE_USE_BUILD=true أو عدم وجود hot يجب أن تُخدم الأصول من الـ build.
     */
    #[Test]
    public function login_page_does_not_use_vite_dev_server_5173(): void
    {
        // سيرفر التطوير الشغال (public/hot) يغيّر الأصول عمداً؛ لا نمسح ملفه من التيست.
        if (is_file(public_path('hot'))) {
            $this->markTestSkipped('Vite dev server is running (public/hot).');
        }

        $response = $this->get(route('login'));
        $response->assertStatus(200);

        $body = $response->getContent();
        // رفض تحميل أصول Vite من منفذ التطوير فقط — لا ترفض ذكر المنفذ داخل سكربتات التشخيص.
        $this->assertDoesNotMatchRegularExpression(
            '/(?:src|href)=["\'][^"\']*:5173[^"\']*["\']/',
            (string) $body,
            'Login page must not load assets from Vite dev server (:5173)'
        );
        $this->assertStringNotContainsString('@vite/client', (string) $body);
        $this->assertStringNotContainsString('http://localhost:5173', (string) $body);
        $this->assertStringNotContainsString('http://127.0.0.1:5173', (string) $body);

        $hasBuild = is_file(public_path('build/manifest.json'));
        if ($hasBuild) {
            $this->assertStringContainsString('/build/', (string) $body, 'When build exists, page should load assets from /build/');
        }
    }
}
