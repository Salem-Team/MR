<?php

namespace Tests\Feature\Exports;

use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * فحص دخان لمسارات التصدير GET: لا 5xx ولا 419، مع استجابات متوقعة للواجهات.
 */
class AllExportEndpointsSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Client $client;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin);
        $this->superadmin->forceFill(['tenant_id' => 1])->save();

        $this->client = Client::create([
            'tenant_id' => 1,
            'name' => 'Smoke Client',
            'email' => 'smoke-client-export@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        // حفظ الفاتورة يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'fiscal_year' => 2026, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->invoice = Invoice::create([
            'tenant_id' => 1,
            'client_id' => $this->client->id,
            'client_name' => $this->client->name,
            'total' => 100,
            'invoice_date' => '2026-03-15',
            'created_by' => $this->superadmin->id,
            'items' => [],
            'currency' => 'EGP',
            'status' => 'sent',
        ]);
    }

    #[Test]
    public function all_export_get_routes_respond_without_server_error(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $from = '/dashboard';

        $urls = [
            'branches.csv' => route('branches.export', ['format' => 'csv']),
            'clients.csv' => route('clients.export', ['format' => 'csv']),
            'client_profile.excel' => route('clients.export-client', ['client' => $this->client->id]).'?format=excel',
            'client_profile.html_print' => route('clients.export-client', ['client' => $this->client->id]).'?format=html',
            'work.contracts.csv' => route('work.contracts.export', ['format' => 'csv']),
            'work.projects.csv' => route('work.projects.export', ['format' => 'csv']),
            'work.tasks.csv' => route('work.tasks.export', ['format' => 'csv']),
            'work.timesheet.csv' => route('work.timesheet.export', ['format' => 'csv']),
            'hr.employees.csv' => route('hr.employees.export', ['format' => 'csv']),
            'hr.departments.csv' => route('hr.departments.export', ['format' => 'csv']),
            'hr.designations.csv' => route('hr.designations.export', ['format' => 'csv']),
            'hr.shifts.csv' => route('hr.shifts.export', ['format' => 'csv']),
            'hr.leaves.csv' => route('hr.leaves.export', ['format' => 'csv']),
            'hr.attendance.csv' => route('hr.attendance.export', ['format' => 'csv']),
            'hr.salaries.csv' => route('hr.salaries.export', ['format' => 'csv']),
            'hr.salaries.inventory.csv' => route('hr.salaries.inventory.export', [
                'format' => 'csv',
                'year' => now()->year,
                'month' => now()->month,
            ]),
            'finance.invoices.list.csv' => route('finance.invoices.export-list', ['format' => 'csv']),
            'finance.invoice.pdf' => route('finance.invoices.export', ['invoice' => $this->invoice->id]),
            'finance.ai_cfo.xlsx' => route('finance.ai-cfo.export', ['format' => 'xlsx']),
            'tickets.csv' => route('tickets.export', ['format' => 'csv']),
            'qr.export' => route('qr.export'),
            'reports.employee_summary.csv' => route('reports.hr.employee-summary.export', ['format' => 'csv']),
            'reports.employee_summary.xlsx' => route('reports.hr.employee-summary.export', ['format' => 'xlsx']),
            // نفس رابط الواجهة (openExportInNewTab) — xlsx افتراضي من الخادم
            'reports.employee_summary.default_url' => route('reports.hr.employee-summary.export'),
            'exports.download.invalid_token' => route('exports.download', ['token' => 'smoke-invalid-export-token']),
        ];

        foreach ($urls as $label => $url) {
            $response = $this->from($from)->get($url);
            $code = $response->getStatusCode();
            $this->assertLessThan(500, $code, "[$label] $url → HTTP $code");
            $this->assertNotSame(419, $code, "[$label] CSRF/session: $url");
            $this->assertContains($code, [200, 302, 400, 403, 404, 422], "[$label] غير متوقع: $code لـ $url");
            $this->assertResponseDoesNotRedirectToLogin($response, $label);
        }

        $financeReportUrl = route('finance.reports.export', ['reportType' => 'cash-flow']);
        $financeResp = $this->from('/finance/reports/cash-flow')->get($financeReportUrl);
        $fc = $financeResp->getStatusCode();
        $this->assertLessThan(500, $fc, "finance.reports.export → $fc");
        $this->assertContains($fc, [200, 302], 'تصدير التقرير المالي يجب أن يعيد تحميل/توجيه');
        $this->assertResponseDoesNotRedirectToLogin($financeResp, 'finance.reports.export');

        $custodyResp = $this->from('/dashboard')->get(route('reports.custodies.export'));
        $cc = $custodyResp->getStatusCode();
        $this->assertLessThan(500, $cc, 'reports.custodies.export');
        $this->assertContains($cc, [200, 302], 'تصدير العهد');
        $this->assertResponseDoesNotRedirectToLogin($custodyResp, 'reports.custodies.export');
    }

    /**
     * مسار الواجهة الفعلي لتصدير كشف العميل: POST JSON (لا تنقل كامل) — يجب أن يرد فوراً.
     */
    #[Test]
    public function finance_client_statement_export_queue_post_returns_json_success(): void
    {
        Queue::fake();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/finance/reports/client-statement')->post(
            route('finance.reports.export.queue', ['reportType' => 'client-statement']),
            [
                'client_id' => $this->client->id,
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-31',
                'format' => 'pdf',
            ],
            [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ],
        );

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $response->assertSessionHas('success');
    }
}
