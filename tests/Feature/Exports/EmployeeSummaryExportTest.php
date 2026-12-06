<?php

namespace Tests\Feature\Exports;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تصدير تقرير ملخص الموظفين: يطابق الواجهة (xlsx افتراضي عند غياب format) + CSV.
 */
class EmployeeSummaryExportTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin);
        $this->superadmin->forceFill(['tenant_id' => 1])->save();
    }

    #[Test]
    public function guest_cannot_access_employee_summary_export(): void
    {
        $response = $this->get(route('reports.hr.employee-summary.export', ['format' => 'csv']));

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function superadmin_downloads_csv_employee_summary(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/reports/hr/employee-summary')
            ->get(route('reports.hr.employee-summary.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition', ''));
    }

    #[Test]
    public function superadmin_downloads_xlsx_employee_summary_default_format(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/reports/hr/employee-summary')
            ->get(route('reports.hr.employee-summary.export'));

        $response->assertOk();
        $this->assertStringContainsString('application/', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition', ''));
    }
}
