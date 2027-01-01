<?php

namespace Tests\Unit\Models;

use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: Salary Model
 *
 * Tests Salary model (current schema: year, month int, bonuses, overtime, net_salary, processed_by)
 */
class SalaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // صرف الراتب يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->startOfYear()->subMonth(), 'end_date' => now()->endOfYear()->addYear(),
            'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
    }

    #[Test]
    public function test_salary_relationships()
    {
        $user = User::factory()->create(['role' => 'employee']);
        $processor = User::factory()->create(['role' => 'hr_manager']);

        $salary = Salary::factory()->create([
            'user_id' => $user->id,
            'processed_by' => $processor->id,
            'status' => 'pending',
        ]);

        $this->assertInstanceOf(User::class, $salary->user);
        $this->assertInstanceOf(User::class, $salary->processor);
        $this->assertEquals($user->id, $salary->user->id);
        $this->assertEquals($processor->id, $salary->processor->id);
        $this->assertTrue($user->salaries()->where('id', $salary->id)->exists());
    }

    #[Test]
    public function test_salary_net_calculation_on_create()
    {
        $user = User::factory()->create(['role' => 'employee']);

        $salary = Salary::create([
            'user_id' => $user->id,
            'year' => (int) Carbon::now()->format('Y'),
            'month' => (int) Carbon::now()->format('n'),
            'base_salary' => 10000.00,
            'bonuses' => 1500.00,
            'deductions' => 800.00,
            'overtime' => 500.00,
            'status' => 'pending',
        ]);

        $expectedNet = 10000 + 1500 - 800 + 500;
        $this->assertEqualsWithDelta($expectedNet, (float) $salary->net_salary, 0.01);
    }

    #[Test]
    public function test_salary_status_label()
    {
        $user = User::factory()->create(['role' => 'employee']);
        $salary = Salary::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->assertSame('قيد الانتظار', $salary->status_label);
        $salary->update(['status' => 'paid']);
        $salary->refresh();
        $this->assertSame('مدفوعة', $salary->status_label);
        $salary->update(['status' => 'cancelled']);
        $salary->refresh();
        $this->assertSame('ملغية', $salary->status_label);
    }

    #[Test]
    public function test_salary_query_scopes()
    {
        $user1 = User::factory()->create(['role' => 'employee']);
        $user2 = User::factory()->create(['role' => 'employee']);
        $y = (int) Carbon::now()->format('Y');
        $m = (int) Carbon::now()->format('n');
        $mLast = (int) Carbon::now()->startOfMonth()->subMonth()->format('n');

        Salary::factory()->create(['user_id' => $user1->id, 'year' => $y, 'month' => $m, 'status' => 'pending']);
        Salary::factory()->create(['user_id' => $user1->id, 'year' => $y, 'month' => $mLast, 'status' => 'paid']);
        Salary::factory()->create(['user_id' => $user2->id, 'year' => $y, 'month' => $m, 'status' => 'paid']);

        $this->assertCount(1, Salary::pending()->get());
        $this->assertCount(2, Salary::paid()->get());
        $this->assertCount(2, Salary::forUser($user1->id)->get());
        $this->assertCount(2, Salary::forPeriod($y, $m)->get());
        $this->assertCount(1, Salary::forPeriod($y, $mLast)->get());
    }

    #[Test]
    public function test_salary_get_breakdown()
    {
        $user = User::factory()->create(['role' => 'employee']);
        $salary = Salary::factory()->create([
            'user_id' => $user->id,
            'base_salary' => 10000,
            'bonuses' => 500,
            'overtime' => 200,
            'deductions' => 300,
            'status' => 'pending',
        ]);

        $breakdown = $salary->getBreakdown();
        $this->assertArrayHasKey('base_salary', $breakdown);
        $this->assertArrayHasKey('bonuses', $breakdown);
        $this->assertArrayHasKey('overtime', $breakdown);
        $this->assertArrayHasKey('_totals', $breakdown);
        $this->assertEqualsWithDelta(10400, $breakdown['_totals']['net_salary'], 0.01); // base + bonuses + overtime - deductions
    }

    #[Test]
    public function test_salary_unique_per_user_per_period()
    {
        $user = User::factory()->create(['role' => 'employee']);
        $y = (int) Carbon::now()->format('Y');
        $m = (int) Carbon::now()->format('n');

        Salary::create([
            'user_id' => $user->id,
            'year' => $y,
            'month' => $m,
            'base_salary' => 10000,
            'net_salary' => 10000,
            'status' => 'pending',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        Salary::create([
            'user_id' => $user->id,
            'year' => $y,
            'month' => $m,
            'base_salary' => 9000,
            'net_salary' => 9000,
            'status' => 'pending',
        ]);
    }
}
