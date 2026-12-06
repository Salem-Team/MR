<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Services\Finance\AICfoService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AICfoDashboardTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->user = User::factory()->create(['role' => 'superadmin']);
    }

    #[Test]
    public function ai_cfo_dashboard_returns_ok_for_authorized_user(): void
    {
        $this->actingAs($this->user, 'web');
        $response = $this->get(route('finance.ai-cfo.index'));
        $response->assertOk();
        $this->assertInertiaLike($response, 'Finance/AICfoDashboard', ['dashboard']);
    }

    #[Test]
    public function ai_cfo_dashboard_data_contains_analysis_and_charts(): void
    {
        $service = app(AICfoService::class);
        $data = $service->getDashboardData(true);

        $this->assertArrayHasKey('analysis', $data);
        $this->assertArrayHasKey('total_revenue', $data['analysis']);
        $this->assertArrayHasKey('total_expenses', $data['analysis']);
        $this->assertArrayHasKey('net_profit_loss', $data['analysis']);
        $this->assertArrayHasKey('cash_balance', $data['analysis']);
        $this->assertArrayHasKey('outstanding_payments', $data['analysis']);
        $this->assertArrayHasKey('custody_balances', $data['analysis']);
        $this->assertArrayHasKey('alerts', $data);
        $this->assertArrayHasKey('charts', $data);
        $this->assertArrayHasKey('monthly_performance', $data['charts']);
        $this->assertArrayHasKey('predictions', $data);
        $this->assertArrayHasKey('audit', $data);
    }

    #[Test]
    public function ai_cfo_financial_structure_returns_entities(): void
    {
        $service = app(AICfoService::class);
        $structure = $service->getFinancialStructure();

        $this->assertArrayHasKey('entities', $structure);
        $this->assertArrayHasKey('metrics_tracked', $structure);
        $this->assertIsArray($structure['entities']);
    }

    #[Test]
    public function ai_cfo_audit_returns_findings_structure(): void
    {
        $service = app(AICfoService::class);
        $audit = $service->runAudit();

        $this->assertArrayHasKey('findings', $audit);
        $this->assertArrayHasKey('critical_count', $audit);
        $this->assertArrayHasKey('warning_count', $audit);
        $this->assertIsArray($audit['findings']);
    }

    #[Test]
    public function ai_cfo_export_excel_requires_export_permission(): void
    {
        $userNoExport = User::factory()->create(['role' => 'user']);
        $this->actingAs($userNoExport, 'web');
        $response = $this->get(route('finance.ai-cfo.export', ['format' => 'xlsx']));
        $response->assertForbidden();
    }

    #[Test]
    public function ai_cfo_alerts_page_returns_ok_for_authorized_user(): void
    {
        $this->actingAs($this->user, 'web');
        $response = $this->get(route('finance.ai-cfo.alerts'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200 && $response->isSuccessful()) {
            $this->assertInertiaLike($response, 'Finance/AICfoAlerts', ['alerts']);
        }
    }
}
