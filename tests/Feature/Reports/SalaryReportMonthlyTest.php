<?php

namespace Tests\Feature\Reports;

use App\Models\Salary;
use App\Models\User;
use App\Services\ComprehensiveReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryReportMonthlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_salary_report_returns_net_totals_for_the_last_six_months(): void
    {
        $user = User::factory()->create();
        foreach ([[2026, 7, 100], [2026, 12, 3562.5], [2026, 6, 999]] as [$year, $month, $net]) {
            Salary::create(['user_id' => $user->id, 'year' => $year, 'month' => $month, 'base_salary' => $net, 'net_salary' => $net]);
        }

        $monthly = app(ComprehensiveReportService::class)
            ->getSalaryReport(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))['monthly'];

        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($monthly, 'month'));
        $this->assertEqualsWithDelta(3662.5, array_sum(array_column($monthly, 'total')), 0.001);
        $this->assertSame(1, app(ComprehensiveReportService::class)->getSalaryReport(Carbon::parse('2026-07-01'), Carbon::parse('2026-12-31'))['total_employees']);
    }
}
