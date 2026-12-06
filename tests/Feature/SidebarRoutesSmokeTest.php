<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\SidebarNavHttpVerifier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * يتأكد أن مسارات السايدبار (GET من config/sidebar_nav_paths.php) تستجيب بـ 200 لسوبر أدمن
 * — يكشف أخطاء الخادم/الصلاحيات؛ لتسجيل المسارات فقط في الإنتاج: php artisan sidebar:verify-routes
 */
#[Group('sidebar')]
class SidebarRoutesSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actingAsSuperAdmin(): self
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function actingAsRole(string $email, string $roleSlug): self
    {
        $user = User::where('email', $email)->firstOrFail();
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    /**
     * @return list<string>
     */
    private function sidebarGetUris(): array
    {
        $uris = config('sidebar_nav_paths.get_uris');

        $this->assertIsArray($uris);
        $this->assertNotEmpty($uris);

        return $uris;
    }

    public function test_sidebar_get_routes_return_200_for_superadmin(): void
    {
        $failures = [];
        foreach ($this->sidebarGetUris() as $uri) {
            $response = $this->actingAsSuperAdmin()->followingRedirects()->get($uri);
            if ($response->status() !== 200) {
                $failures[] = sprintf('%s → HTTP %s', $uri, $response->status());

                continue;
            }
            $body = $response->getContent();
            if (! is_string($body) || ! SidebarNavHttpVerifier::looksLikeInertiaPageResponse($body)) {
                $failures[] = sprintf('%s → HTTP 200 but missing Inertia page shell', $uri);
            }
        }

        $this->assertSame(
            [],
            $failures,
            "روابط السايدبار التالية لم تُرجع 200:\n".implode("\n", $failures)
        );
    }

    public function test_sidebar_get_routes_never_return_5xx_for_limited_roles(): void
    {
        $roleActors = [
            ['admin@demo.com', 'admin'],
            ['staff@demo.com', 'staff'],
            ['employee@demo.com', 'employee'],
        ];

        $criticalUris = [
            '/branches',
            '/finance',
            '/finance/chart-of-accounts',
            '/finance/journal-entries',
            '/finance/fiscal-periods',
            '/finance/invoices',
            '/finance/government-invoices',
            '/finance/credit-notes',
            '/finance/payments',
            '/finance/bank-accounts',
            '/finance/reconciliations',
            '/finance/expenses',
            '/finance/petty-cash',
            '/finance/reports/trial-balance',
            '/finance/reports/balance-sheet',
            '/finance/reports/income-statement',
            '/finance/reports/accounts-receivable',
            '/finance/reports/accounts-payable',
            '/finance/reports/expense-report',
            '/finance/reports/project-profitability',
            '/finance/reports/custom',
            '/hr',
            '/hr/employees',
            '/hr/departments',
            '/hr/designations',
            '/hr/shifts',
            '/hr/salaries',
            '/hr/salaries/inventory',
        ];

        $failures = [];

        foreach ($roleActors as [$email, $roleSlug]) {
            foreach ($criticalUris as $uri) {
                $response = $this->actingAsRole($email, $roleSlug)->get($uri);
                $status = $response->status();
                if ($status >= 500) {
                    $failures[] = sprintf('%s (%s) %s → HTTP %s', $email, $roleSlug, $uri, $status);

                    continue;
                }

                $body = $response->getContent();
                if (($status === 200 || $status === 403) && (! is_string($body) || trim($body) === '')) {
                    $failures[] = sprintf('%s (%s) %s → HTTP %s with empty body', $email, $roleSlug, $uri, $status);
                }
            }
        }

        $this->assertSame(
            [],
            $failures,
            "يوجد مسارات تُنتج 5xx/استجابة فارغة للمستخدمين محدودي الصلاحيات:\n".implode("\n", $failures)
        );
    }
}
