<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\KPI;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Kpi\KpiCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KpiCalculationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function task_completion_percentage_counts_tasks_overlapping_period(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $this->actingAs($user);

        $tenantId = $user->tenant_id;
        $project = Project::create([
            'tenant_id' => $tenantId,
            'name' => 'KPI Test Project',
            'code' => 'KPI-P1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $start = '2026-01-01';
        $end = '2026-01-31';

        Task::create([
            'tenant_id' => $tenantId,
            'name' => 'A',
            'project_id' => $project->id,
            'assigned_to' => $user->id,
            'status' => 'completed',
            'start_date' => '2026-01-05',
            'due_date' => '2026-01-20',
            'created_by' => $user->id,
        ]);
        Task::create([
            'tenant_id' => $tenantId,
            'name' => 'B',
            'project_id' => $project->id,
            'assigned_to' => $user->id,
            'status' => 'todo',
            'start_date' => '2026-01-06',
            'due_date' => '2026-01-25',
            'created_by' => $user->id,
        ]);
        Task::create([
            'tenant_id' => $tenantId,
            'name' => 'Outside',
            'project_id' => $project->id,
            'assigned_to' => $user->id,
            'status' => 'todo',
            'start_date' => '2025-06-01',
            'due_date' => '2025-06-15',
            'created_by' => $user->id,
        ]);

        $kpi = KPI::create([
            'tenant_id' => $tenantId,
            'name' => 'Completion',
            'calculation_type' => 'dynamic',
            'calculation_rule' => [
                'type' => 'task_completion_percentage',
                'performance_direction' => 'higher_is_better',
                'status_filter' => ['todo', 'in_progress', 'review', 'completed'],
            ],
            'target_value' => 90,
            'unit' => 'percentage',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $service = app(KpiCalculationService::class);
        $value = $service->calculate($kpi, $start, $end);

        $this->assertSame(50.0, $value);
    }

    #[Test]
    public function lower_is_better_performance_ratio_inverts_correctly(): void
    {
        $kpi = new KPI([
            'calculation_rule' => ['performance_direction' => 'lower_is_better'],
        ]);
        $service = app(KpiCalculationService::class);

        $this->assertSame(200.0, $service->performanceRatio(5000, 10000, $kpi));
        $this->assertSame(100.0, $service->performanceRatio(10000, 10000, $kpi));
    }

    #[Test]
    public function finance_net_profit_matches_revenue_minus_expenses_in_range(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $this->actingAs($user);
        $tenantId = $user->tenant_id;
        // حفظ الفاتورة والمصروف يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'fiscal_year' => 2026, 'period_number' => 1, 'status' => 'Open',
        ]);

        $client = Client::create([
            'tenant_id' => $tenantId,
            'name' => 'KPI Finance Client',
            'email' => 'kpi-finance@test.com',
            'phone' => '+201000000000',
            'status' => Client::STATUS_ACTIVE,
        ]);

        Invoice::create([
            'tenant_id' => $tenantId,
            'client_id' => $client->id,
            'client_name' => $client->name,
            'client_email' => $client->email,
            'invoice_date' => '2026-02-10',
            'total' => 1000,
            'subtotal' => 1000,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => 'paid',
            'currency' => 'EGP',
            'created_by' => $user->id,
        ]);

        Expense::create([
            'tenant_id' => $tenantId,
            'category' => 'office',
            'amount' => 250,
            'currency' => 'EGP',
            'status' => 'approved',
            'expense_date' => '2026-02-12',
            'description' => 'KPI test expense',
            'created_by' => $user->id,
        ]);

        $kpi = KPI::create([
            'tenant_id' => $tenantId,
            'name' => 'Net profit',
            'calculation_type' => 'dynamic',
            'calculation_rule' => [
                'type' => 'finance_net_profit',
                'performance_direction' => 'higher_is_better',
            ],
            'target_value' => 500,
            'unit' => 'currency',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $service = app(KpiCalculationService::class);
        $value = $service->calculate($kpi, '2026-02-01', '2026-02-28');

        $this->assertSame(750.0, $value);
    }

    #[Test]
    public function project_completion_rate_is_share_of_completed_in_scope(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $this->actingAs($user);
        $tenantId = $user->tenant_id;

        Project::create([
            'tenant_id' => $tenantId,
            'name' => 'Done in March',
            'code' => 'KPI-PC1',
            'status' => 'completed',
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-15',
            'progress' => 100,
        ]);
        Project::create([
            'tenant_id' => $tenantId,
            'name' => 'Still going',
            'code' => 'KPI-PC2',
            'status' => 'in_progress',
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-25',
            'progress' => 40,
        ]);
        Project::create([
            'tenant_id' => $tenantId,
            'name' => 'Cancelled ignore',
            'code' => 'KPI-PC3',
            'status' => 'cancelled',
            'start_date' => '2026-03-05',
            'end_date' => '2026-03-20',
            'progress' => 0,
        ]);

        $kpi = KPI::create([
            'tenant_id' => $tenantId,
            'name' => 'Completion rate',
            'calculation_type' => 'dynamic',
            'calculation_rule' => [
                'type' => 'project_completion_rate',
                'performance_direction' => 'higher_is_better',
            ],
            'target_value' => 80,
            'unit' => 'percentage',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $service = app(KpiCalculationService::class);
        $value = $service->calculate($kpi, '2026-03-01', '2026-03-31');

        $this->assertSame(50.0, $value);
    }

    #[Test]
    public function performance_ratio_handles_null_calculation_rule_like_manual_kpi(): void
    {
        $kpi = new KPI([
            'calculation_type' => 'manual',
            'calculation_rule' => null,
        ]);
        $service = app(KpiCalculationService::class);

        $this->assertSame(80.0, $service->performanceRatio(80, 100, $kpi));
    }
}
