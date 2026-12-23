<?php

namespace Tests\Feature\Reports;

use App\Jobs\ExportReportJob;
use App\Models\Branch;
use App\Models\Custody;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تصدير تقرير العهد: مسار GET يجدول ExportReportJob ثم يعيد التوجيه (لا يُرجع Excel في نفس الطلب).
 */
class CustodyReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        // حفظ المستندات المحاسبية يتطلب فترة مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->subYears(2), 'end_date' => now()->addYear(),
            'fiscal_year' => (int) now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    #[Test]
    public function export_redirects_authenticated_user_and_queues_job(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/dashboard')->get(route('reports.custodies.export'));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Queue::assertPushed(ExportReportJob::class, function (ExportReportJob $job) {
            return $job->kind === 'custody_excel'
                && $job->userId === (int) $this->superadmin->id
                && isset($job->params['filename'])
                && str_contains((string) $job->params['filename'], 'custody_report')
                && str_ends_with((string) $job->params['filename'], '.xlsx');
        });
    }

    #[Test]
    public function export_redirects_guest_to_login(): void
    {
        $response = $this->get(route('reports.custodies.export'));

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function export_with_date_filters_passes_filename_with_dates_to_job(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/dashboard')->get(route('reports.custodies.export', [
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Queue::assertPushed(ExportReportJob::class, function (ExportReportJob $job) {
            return $job->kind === 'custody_excel'
                && ($job->params['start_date'] ?? null) === '2024-01-01'
                && ($job->params['end_date'] ?? null) === '2024-12-31'
                && ($job->params['filename'] ?? '') === 'custody_report_2024-01-01_2024-12-31.xlsx';
        });
    }

    #[Test]
    public function export_with_invalid_dates_queues_job_with_null_dates_and_fallback_filename(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/dashboard')->get(route('reports.custodies.export', [
            'start_date' => 'not-a-date',
            'end_date' => 'invalid',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Queue::assertPushed(ExportReportJob::class, function (ExportReportJob $job) {
            if ($job->kind !== 'custody_excel') {
                return false;
            }
            $fn = (string) ($job->params['filename'] ?? '');

            return ($job->params['start_date'] ?? null) === null
                && ($job->params['end_date'] ?? null) === null
                && preg_match('/^custody_report_\d{4}-\d{2}-\d{2}\.xlsx$/', $fn) === 1;
        });
    }

    #[Test]
    public function export_with_branch_and_employee_filters_passes_ids_to_job(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $branch = Branch::create(['name' => 'فرع تجريبي', 'code' => 'BR-X', 'is_active' => true]);
        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        $response = $this->from('/dashboard')->get(route('reports.custodies.export', [
            'branch_id' => $branch->id,
            'employee_id' => $employee->id,
        ]));

        $response->assertRedirect();

        Queue::assertPushed(ExportReportJob::class, function (ExportReportJob $job) use ($branch, $employee) {
            return $job->kind === 'custody_excel'
                && (string) ($job->params['branch_id'] ?? '') === (string) $branch->id
                && (string) ($job->params['employee_id'] ?? '') === (string) $employee->id;
        });
    }

    #[Test]
    public function export_with_custodies_in_db_still_queues_job_not_inline_file(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        Custody::create([
            'code' => 'CUST-TEST-001',
            'amount' => 5000,
            'total_expenses' => 0,
            'remaining_amount' => 5000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);

        $response = $this->from('/dashboard')->get(route('reports.custodies.export'));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        Queue::assertPushed(ExportReportJob::class, 1);
    }

    #[Test]
    public function export_empty_report_queues_job(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/dashboard')->get(route('reports.custodies.export'));

        $response->assertRedirect();
        Queue::assertPushed(ExportReportJob::class, 1);
    }
}
