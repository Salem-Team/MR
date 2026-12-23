<?php

namespace Tests\Feature\Finance;

use App\Jobs\ExportReportJob;
use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تصدير التقارير المالية (طابور) يجب أن يكون متاحاً لمن يملك عرض التقارير، دون طلب صلاحية تصدير منفصلة.
 */
class FinanceReportQueuedExportAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function employee_with_reports_view_can_queue_client_statement_export(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        // staff يملك finance.reports.view (حزمة العرض/الإنشاء) — بوابة employee لا تملكها
        $employee = User::where('email', 'staff@demo.com')->first();
        $this->assertNotNull($employee);
        $this->actingAs($employee, 'web');

        $client = Client::create([
            'name' => 'Export Test Client',
            'email' => 'export-test-client@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        $statement = route('finance.reports.client-statement', [
            'client_id' => $client->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);

        $export = route('finance.reports.export', ['reportType' => 'client-statement'])
            .'?client_id='.$client->id.'&start_date=2026-01-01&end_date=2026-01-31';

        $response = $this->from($statement)->get($export);

        $this->assertResponseDoesNotRedirectToLogin($response, 'finance.client-statement.export');
        $response->assertRedirect($statement);
    }

    #[Test]
    public function post_export_queue_returns_json_and_flashes_success(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $employee = User::where('email', 'staff@demo.com')->first();
        $this->assertNotNull($employee);
        $this->actingAs($employee, 'web');

        $client = Client::create([
            'name' => 'Queue POST Client',
            'email' => 'queue-post-client@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => '2026-01', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
            'fiscal_year' => 2026, 'period_number' => 1, 'status' => 'Open',
        ]);
        Invoice::create([
            'client_id' => $client->id,
            'client_name' => $client->name,
            'total' => 250,
            'invoice_date' => '2026-01-15',
            'created_by' => $employee->id,
            'items' => [],
            'currency' => 'EGP',
            'status' => 'sent',
        ]);

        Queue::fake();

        $response = $this->from('/finance/reports/client-statement')->post(
            route('finance.reports.export.queue', ['reportType' => 'client-statement']),
            [
                'client_id' => $client->id,
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-31',
                'format' => 'pdf',
            ],
            [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ],
        );

        $this->assertResponseDoesNotRedirectToLogin($response, 'finance.export.queue.post');
        $response->assertOk();
        $response->assertJson(['success' => true]);
        $response->assertSessionHas('success');

        Queue::assertPushed(ExportReportJob::class, function (ExportReportJob $job) use ($client) {
            return $job->kind === 'finance'
                && ($job->params['report_type'] ?? '') === 'client-statement'
                && (int) ($job->params['client_id'] ?? 0) === $client->id;
        });
    }
}
