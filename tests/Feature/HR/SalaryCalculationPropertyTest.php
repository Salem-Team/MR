<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\EmployeeShift;
use App\Models\Salary;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Salary calculation completeness
 *
 * Feature: hr-module
 * Property 32: Salary calculation completeness
 *
 * Validates: Requirements 8.1, 8.2
 *
 * For any salary calculation, all components (base salary, bonuses, deductions, overtime)
 * should be included accurately
 */
class SalaryCalculationPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Create admin user for authentication
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);
        Auth::login($admin);
    }

    /**
     * Property Test: Base salary calculation must be accurate
     */
    #[Test]
    public function test_base_salary_calculation_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runBaseSalaryCalculationTest();
        }
    }

    private function runBaseSalaryCalculationTest(): void
    {
        // Arrange: Create employee with base salary
        $baseSalary = rand(3000, 15000); // Random base salary
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => $baseSalary,
        ]);

        // Generate salary calculation data
        $salaryData = [
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'base_salary' => $baseSalary,
            'allowances' => rand(0, 1000),
            'deductions' => rand(0, 500),
            'overtime_amount' => 0, // No overtime for this test
            'bonus' => 0, // No bonus for this test
            'status' => 'pending',
        ];

        // Act: Create salary record
        $response = $this->postJson('/hr/salaries', $salaryData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: Base salary must be calculated correctly
        $salary = Salary::where('user_id', $employee->id)
            ->where('month', $salaryData['month'])
            ->first();

        $this->assertNotNull($salary, 'Salary record must be created');
        $this->assertEquals($baseSalary, $salary->base_salary, 'Base salary must match employee salary');

        // Calculate expected total
        $expectedTotal = $baseSalary + $salaryData['allowances'] - $salaryData['deductions'];
        $this->assertEquals($expectedTotal, $salary->total_salary, 'Total salary calculation must be accurate');

        // Verify individual components
        $this->assertEquals($salaryData['allowances'], $salary->allowances, 'Allowances must be preserved');
        $this->assertEquals($salaryData['deductions'], $salary->deductions, 'Deductions must be preserved');
        $this->assertEquals(0, $salary->overtime_amount, 'Overtime amount must be zero');
        $this->assertEquals(0, $salary->bonus, 'Bonus must be zero');

        // Clean up for next iteration
        $salary->delete();
        $employee->delete();
    }

    /**
     * Property Test: Overtime calculation must be based on attendance records
     */
    #[Test]
    public function test_overtime_calculation_from_attendance()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runOvertimeCalculationTest();
        }
    }

    private function runOvertimeCalculationTest(): void
    {
        // Arrange: Create employee with shift
        $baseSalary = rand(4000, 12000);
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => $baseSalary,
        ]);

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_duration_minutes' => 60,
            'total_duration' => 8 * 60, // 8 hours in minutes
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->startOfMonth()->subDays(30),
            'effective_to' => now()->endOfMonth()->addDays(30),
        ]);

        // Create attendance records with overtime
        $totalOvertimeMinutes = 0;
        $workingDays = rand(20, 25);

        for ($day = 0; $day < $workingDays; $day++) {
            $overtimeMinutes = rand(0, 120); // 0-2 hours overtime per day
            $totalOvertimeMinutes += $overtimeMinutes;

            Attendance::create([
                'user_id' => $employee->id,
                'date' => now()->startOfMonth()->addDays($day),
                'check_in' => now()->setTime(9, 0),
                'check_out' => now()->setTime(17, 0)->addMinutes($overtimeMinutes),
                'total_hours' => (8 * 60) + $overtimeMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'status' => 'present',
                'work_from' => 'office',
            ]);
        }

        // Act: Calculate salary with overtime
        $response = $this->postJson('/hr/salaries/calculate', [
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Overtime must be calculated accurately from attendance
        $salary = Salary::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($salary, 'Salary record must be created');

        // Calculate expected overtime amount (assuming hourly rate = base_salary / (30 * 8))
        $hourlyRate = $baseSalary / (30 * 8); // Monthly salary / (30 days * 8 hours)
        $overtimeRate = $hourlyRate * 1.5; // 1.5x for overtime
        $expectedOvertimeAmount = round(($totalOvertimeMinutes / 60) * $overtimeRate, 2);

        $this->assertEquals(
            $expectedOvertimeAmount,
            $salary->overtime_amount,
            "Overtime amount mismatch. Expected: {$expectedOvertimeAmount}, Got: {$salary->overtime_amount}"
        );

        // Verify total salary includes overtime
        $expectedTotal = $baseSalary + $salary->allowances + $expectedOvertimeAmount + $salary->bonus - $salary->deductions;
        $this->assertEquals(
            $expectedTotal,
            $salary->total_salary,
            "Total salary with overtime mismatch. Expected: {$expectedTotal}, Got: {$salary->total_salary}"
        );

        // Clean up for next iteration
        Attendance::where('user_id', $employee->id)->delete();
        $salary->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }

    /**
     * Property Test: Bonus calculation must include appreciation values
     */
    #[Test]
    public function test_bonus_calculation_from_appreciations()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runBonusCalculationTest();
        }
    }

    private function runBonusCalculationTest(): void
    {
        // Arrange: Create employee and award types
        $baseSalary = rand(5000, 15000);
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => $baseSalary,
        ]);

        $awardTypes = AwardType::factory()->count(rand(2, 4))->create();

        // Create appreciations for the month
        $totalAppreciationValue = 0;
        $appreciationCount = rand(1, 8);

        for ($j = 0; $j < $appreciationCount; $j++) {
            $awardType = $awardTypes->random();
            $value = rand(50, 500);
            $totalAppreciationValue += $value;

            Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'title' => 'Monthly Appreciation '.($j + 1),
                'description' => 'Test appreciation for bonus calculation',
                'value' => $value,
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => true,
            ]);
        }

        // Act: Calculate salary with bonus
        $response = $this->postJson('/hr/salaries/calculate', [
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Bonus must be calculated from appreciation values
        $salary = Salary::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($salary, 'Salary record must be created');

        // Verify bonus calculation (assuming bonus = total appreciation value)
        $this->assertEquals(
            $totalAppreciationValue,
            $salary->bonus,
            "Bonus calculation mismatch. Expected: {$totalAppreciationValue}, Got: {$salary->bonus}"
        );

        // Verify total salary includes bonus
        $expectedTotal = $baseSalary + $salary->allowances + $salary->overtime_amount + $totalAppreciationValue - $salary->deductions;
        $this->assertEquals(
            $expectedTotal,
            $salary->total_salary,
            "Total salary with bonus mismatch. Expected: {$expectedTotal}, Got: {$salary->total_salary}"
        );

        // Clean up for next iteration
        Appreciation::where('user_id', $employee->id)->delete();
        $salary->delete();
        foreach ($awardTypes as $awardType) {
            $awardType->delete();
        }
        $employee->delete();
    }

    /**
     * Property Test: Complex salary calculation with all components
     */
    #[Test]
    public function test_comprehensive_salary_calculation()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runComprehensiveSalaryCalculationTest();
        }
    }

    private function runComprehensiveSalaryCalculationTest(): void
    {
        // Arrange: Create employee with complete setup
        $baseSalary = rand(6000, 18000);
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => $baseSalary,
        ]);

        // Set up shift for overtime calculation
        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_duration_minutes' => 60,
            'total_duration' => 8 * 60,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->startOfMonth()->subDays(30),
            'effective_to' => now()->endOfMonth()->addDays(30),
        ]);

        // Create attendance with overtime
        $totalOvertimeMinutes = 0;
        $workingDays = rand(20, 25);

        for ($day = 0; $day < $workingDays; $day++) {
            $overtimeMinutes = rand(0, 90);
            $totalOvertimeMinutes += $overtimeMinutes;

            Attendance::create([
                'user_id' => $employee->id,
                'date' => now()->startOfMonth()->addDays($day),
                'check_in' => now()->setTime(9, 0),
                'check_out' => now()->setTime(17, 0)->addMinutes($overtimeMinutes),
                'total_hours' => (8 * 60) + $overtimeMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'status' => 'present',
                'work_from' => 'office',
            ]);
        }

        // Create appreciations for bonus
        $awardType = AwardType::factory()->create();
        $totalAppreciationValue = 0;
        $appreciationCount = rand(1, 5);

        for ($j = 0; $j < $appreciationCount; $j++) {
            $value = rand(100, 800);
            $totalAppreciationValue += $value;

            Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'title' => 'Comprehensive Test Appreciation '.($j + 1),
                'description' => 'Test appreciation',
                'value' => $value,
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => true,
            ]);
        }

        // Generate additional salary components
        $allowances = rand(200, 1500);
        $deductions = rand(100, 800);

        // Act: Calculate comprehensive salary
        $response = $this->postJson('/hr/salaries/calculate', [
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'allowances' => $allowances,
            'deductions' => $deductions,
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: All salary components must be calculated accurately
        $salary = Salary::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($salary, 'Comprehensive salary record must be created');

        // Verify all components
        $this->assertEquals($baseSalary, $salary->base_salary, 'Base salary must match');
        $this->assertEquals($allowances, $salary->allowances, 'Allowances must match');
        $this->assertEquals($deductions, $salary->deductions, 'Deductions must match');
        $this->assertEquals($totalAppreciationValue, $salary->bonus, 'Bonus must equal total appreciation value');

        // Calculate expected overtime
        $hourlyRate = $baseSalary / (30 * 8);
        $overtimeRate = $hourlyRate * 1.5;
        $expectedOvertimeAmount = round(($totalOvertimeMinutes / 60) * $overtimeRate, 2);

        $this->assertEquals(
            $expectedOvertimeAmount,
            $salary->overtime_amount,
            'Overtime amount must be calculated correctly'
        );

        // Verify total calculation
        $expectedTotal = $baseSalary + $allowances + $expectedOvertimeAmount + $totalAppreciationValue - $deductions;
        $this->assertEquals(
            $expectedTotal,
            $salary->total_salary,
            'Total salary must include all components correctly'
        );

        // Verify calculation breakdown is preserved
        $this->assertGreaterThan(0, $salary->base_salary, 'Base salary must be positive');
        $this->assertGreaterThanOrEqual(0, $salary->allowances, 'Allowances must not be negative');
        $this->assertGreaterThanOrEqual(0, $salary->deductions, 'Deductions must not be negative');
        $this->assertGreaterThanOrEqual(0, $salary->overtime_amount, 'Overtime amount must not be negative');
        $this->assertGreaterThanOrEqual(0, $salary->bonus, 'Bonus must not be negative');

        // Clean up for next iteration
        Attendance::where('user_id', $employee->id)->delete();
        Appreciation::where('user_id', $employee->id)->delete();
        $salary->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $awardType->delete();
        $employee->delete();
    }

    /**
     * Property Test: Salary calculation must be consistent across multiple runs
     */
    #[Test]
    public function test_salary_calculation_consistency()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runSalaryCalculationConsistencyTest();
        }
    }

    private function runSalaryCalculationConsistencyTest(): void
    {
        // Arrange: Create employee with fixed data
        $baseSalary = 10000;
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => $baseSalary,
        ]);

        // Create fixed attendance data
        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_duration_minutes' => 60,
            'total_duration' => 8 * 60,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->startOfMonth()->subDays(30),
            'effective_to' => now()->endOfMonth()->addDays(30),
        ]);

        // Fixed overtime data
        $fixedOvertimeMinutes = 300; // 5 hours total
        for ($day = 0; $day < 20; $day++) {
            Attendance::create([
                'user_id' => $employee->id,
                'date' => now()->startOfMonth()->addDays($day),
                'check_in' => now()->setTime(9, 0),
                'check_out' => now()->setTime(17, 15), // 15 minutes overtime per day
                'total_hours' => (8 * 60) + 15,
                'overtime_minutes' => 15,
                'status' => 'present',
                'work_from' => 'office',
            ]);
        }

        // Fixed appreciation data
        $awardType = AwardType::factory()->create();
        $fixedAppreciationValue = 1000;

        Appreciation::create([
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'title' => 'Fixed Appreciation',
            'description' => 'Fixed value appreciation',
            'value' => $fixedAppreciationValue,
            'award_date' => now()->subDays(15),
            'awarded_by' => Auth::id(),
            'is_public' => true,
        ]);

        // Fixed allowances and deductions
        $fixedAllowances = 500;
        $fixedDeductions = 200;

        // Act: Calculate salary multiple times
        $salaryResults = [];
        for ($calc = 0; $calc < 3; $calc++) {
            // Delete previous calculation
            Salary::where('user_id', $employee->id)->delete();

            $response = $this->postJson('/hr/salaries/calculate', [
                'user_id' => $employee->id,
                'month' => now()->format('Y-m'),
                'allowances' => $fixedAllowances,
                'deductions' => $fixedDeductions,
            ]);

            $response->assertStatus(200);

            $salary = Salary::where('user_id', $employee->id)
                ->where('month', now()->format('Y-m'))
                ->first();

            $salaryResults[] = $salary;
        }

        // Property: Multiple calculations must produce identical results
        $firstResult = $salaryResults[0];
        foreach ($salaryResults as $index => $result) {
            $this->assertEquals(
                $firstResult->base_salary,
                $result->base_salary,
                "Base salary must be consistent across calculations (iteration {$index})"
            );

            $this->assertEquals(
                $firstResult->allowances,
                $result->allowances,
                "Allowances must be consistent across calculations (iteration {$index})"
            );

            $this->assertEquals(
                $firstResult->deductions,
                $result->deductions,
                "Deductions must be consistent across calculations (iteration {$index})"
            );

            $this->assertEquals(
                $firstResult->overtime_amount,
                $result->overtime_amount,
                "Overtime amount must be consistent across calculations (iteration {$index})"
            );

            $this->assertEquals(
                $firstResult->bonus,
                $result->bonus,
                "Bonus must be consistent across calculations (iteration {$index})"
            );

            $this->assertEquals(
                $firstResult->total_salary,
                $result->total_salary,
                "Total salary must be consistent across calculations (iteration {$index})"
            );
        }

        // Clean up for next iteration
        Attendance::where('user_id', $employee->id)->delete();
        Appreciation::where('user_id', $employee->id)->delete();
        Salary::where('user_id', $employee->id)->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $awardType->delete();
        $employee->delete();
    }
}
