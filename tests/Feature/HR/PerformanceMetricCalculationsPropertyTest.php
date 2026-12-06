<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\EmployeePerformance;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Performance metric calculation accuracy
 *
 * Feature: hr-module
 * Property 26: Performance metric calculation accuracy
 *
 * Validates: Requirements 6.3, 6.4
 *
 * For any employee's monthly performance, attendance percentages and late counts
 * should be calculated accurately from attendance records
 */
class PerformanceMetricCalculationsPropertyTest extends TestCase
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
     * Property Test: Attendance percentage calculation must be accurate
     */
    #[Test]
    public function test_attendance_percentage_calculation_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runAttendancePercentageCalculationTest();
        }
    }

    private function runAttendancePercentageCalculationTest(): void
    {
        // Arrange: Create employee with shift
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_duration_minutes' => 60,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->startOfMonth()->subDays(30),
            'effective_to' => now()->endOfMonth()->addDays(30),
        ]);

        // Generate random attendance data for the month
        $workingDays = rand(20, 25); // Typical working days in a month
        $presentDays = rand(15, $workingDays); // Some days present
        $lateDays = rand(0, min(5, $presentDays)); // Some late days

        $attendanceRecords = [];
        $currentDate = now()->startOfMonth();

        // Create attendance records
        for ($day = 0; $day < $workingDays; $day++) {
            $date = $currentDate->copy()->addDays($day);
            $isPresent = $day < $presentDays;
            $isLate = $isPresent && $day < $lateDays;

            if ($isPresent) {
                $checkInTime = $date->copy()->setTime(9, 0)->addMinutes($isLate ? rand(1, 60) : rand(-15, 0));
                $checkOutTime = $checkInTime->copy()->addHours(8);

                $attendance = Attendance::create([
                    'user_id' => $employee->id,
                    'date' => $date,
                    'check_in' => $checkInTime,
                    'check_out' => $checkOutTime,
                    'total_hours' => 8 * 60, // 8 hours in minutes
                    'is_late' => $isLate,
                    'late_minutes' => $isLate ? rand(1, 60) : 0,
                    'status' => 'present',
                    'work_from' => 'office',
                ]);

                $attendanceRecords[] = $attendance;
            }
        }

        // Act: Calculate performance metrics
        $response = $this->postJson('/hr/appreciations/calculate-performance', [
            'month' => now()->format('Y-m'),
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Attendance percentage must be calculated accurately
        $performance = EmployeePerformance::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($performance, 'Performance record must be created');

        // Calculate expected attendance percentage
        $expectedAttendancePercentage = round(($presentDays / $workingDays) * 100, 2);

        $this->assertEquals(
            $expectedAttendancePercentage,
            $performance->attendance_percentage,
            "Attendance percentage mismatch. Expected: {$expectedAttendancePercentage}, Got: {$performance->attendance_percentage}"
        );

        // Verify late count accuracy
        $this->assertEquals(
            $lateDays,
            $performance->late_count,
            "Late count mismatch. Expected: {$lateDays}, Got: {$performance->late_count}"
        );

        // Verify total working days
        $this->assertEquals(
            $workingDays,
            $performance->total_working_days,
            "Total working days mismatch. Expected: {$workingDays}, Got: {$performance->total_working_days}"
        );

        // Verify present days
        $this->assertEquals(
            $presentDays,
            $performance->present_days,
            "Present days mismatch. Expected: {$presentDays}, Got: {$performance->present_days}"
        );

        // Clean up for next iteration
        foreach ($attendanceRecords as $attendance) {
            $attendance->delete();
        }
        $performance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }

    /**
     * Property Test: Appreciation score calculation must be accurate
     */
    #[Test]
    public function test_appreciation_score_calculation_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runAppreciationScoreCalculationTest();
        }
    }

    private function runAppreciationScoreCalculationTest(): void
    {
        // Arrange: Create employee and award types
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        $awardTypes = AwardType::factory()->count(rand(2, 4))->create();

        // Generate random appreciations for the month
        $appreciationCount = rand(0, 8);
        $totalAppreciationValue = 0;
        $createdAppreciations = [];

        for ($j = 0; $j < $appreciationCount; $j++) {
            $awardType = $awardTypes->random();
            $value = rand(50, 500);
            $totalAppreciationValue += $value;

            $appreciation = Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'title' => 'Monthly Appreciation '.($j + 1),
                'description' => 'Test appreciation',
                'value' => $value,
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => true,
            ]);

            $createdAppreciations[] = $appreciation;
        }

        // Act: Calculate performance metrics
        $response = $this->postJson('/hr/appreciations/calculate-performance', [
            'month' => now()->format('Y-m'),
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Appreciation score must be calculated accurately
        $performance = EmployeePerformance::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($performance, 'Performance record must be created');

        // Verify appreciation count
        $this->assertEquals(
            $appreciationCount,
            $performance->total_appreciations,
            "Appreciation count mismatch. Expected: {$appreciationCount}, Got: {$performance->total_appreciations}"
        );

        // Verify appreciation score calculation (based on total value)
        $expectedAppreciationScore = min(100, ($totalAppreciationValue / 10)); // Assuming 10 points per unit value, max 100
        $expectedAppreciationScore = round($expectedAppreciationScore, 2);

        $this->assertEquals(
            $expectedAppreciationScore,
            $performance->appreciation_score,
            "Appreciation score mismatch. Expected: {$expectedAppreciationScore}, Got: {$performance->appreciation_score}"
        );

        // Clean up for next iteration
        foreach ($createdAppreciations as $appreciation) {
            $appreciation->delete();
        }
        $performance->delete();
        foreach ($awardTypes as $awardType) {
            $awardType->delete();
        }
        $employee->delete();
    }

    /**
     * Property Test: Overall performance score calculation must be accurate
     */
    #[Test]
    public function test_overall_performance_score_calculation()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runOverallScoreCalculationTest();
        }
    }

    private function runOverallScoreCalculationTest(): void
    {
        // Arrange: Create employee with complete performance data
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        $shift = Shift::factory()->create();
        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->startOfMonth()->subDays(30),
            'effective_to' => now()->endOfMonth()->addDays(30),
        ]);

        // Create attendance data
        $workingDays = rand(20, 25);
        $presentDays = rand(15, $workingDays);
        $attendancePercentage = round(($presentDays / $workingDays) * 100, 2);

        for ($day = 0; $day < $presentDays; $day++) {
            Attendance::create([
                'user_id' => $employee->id,
                'date' => now()->startOfMonth()->addDays($day),
                'check_in' => now()->setTime(9, 0),
                'check_out' => now()->setTime(17, 0),
                'total_hours' => 8 * 60,
                'status' => 'present',
                'work_from' => 'office',
            ]);
        }

        // Create appreciation data
        $awardType = AwardType::factory()->create();
        $appreciationValue = rand(100, 1000);
        $appreciationScore = min(100, $appreciationValue / 10);

        Appreciation::create([
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'title' => 'Test Appreciation',
            'description' => 'Test',
            'value' => $appreciationValue,
            'award_date' => now(),
            'awarded_by' => Auth::id(),
            'is_public' => true,
        ]);

        // Act: Calculate performance metrics
        $response = $this->postJson('/hr/appreciations/calculate-performance', [
            'month' => now()->format('Y-m'),
        ]);

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Overall score must be calculated correctly
        $performance = EmployeePerformance::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->first();

        $this->assertNotNull($performance, 'Performance record must be created');

        // Calculate expected overall score (weighted average)
        $attendanceWeight = 0.7; // 70% weight for attendance
        $appreciationWeight = 0.3; // 30% weight for appreciations

        $expectedOverallScore = round(
            ($attendancePercentage * $attendanceWeight) + ($appreciationScore * $appreciationWeight),
            2
        );

        $this->assertEquals(
            $expectedOverallScore,
            $performance->overall_score,
            "Overall score mismatch. Expected: {$expectedOverallScore}, Got: {$performance->overall_score}"
        );

        // Verify grade assignment based on overall score
        $expectedGrade = $this->calculateGrade($expectedOverallScore);
        $this->assertEquals(
            $expectedGrade,
            $performance->grade,
            "Grade mismatch. Expected: {$expectedGrade}, Got: {$performance->grade}"
        );

        // Clean up for next iteration
        Attendance::where('user_id', $employee->id)->delete();
        Appreciation::where('user_id', $employee->id)->delete();
        $performance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $awardType->delete();
        $employee->delete();
    }

    /**
     * Helper method to calculate grade based on score
     */
    private function calculateGrade(float $score): string
    {
        if ($score >= 90) {
            return 'A';
        }
        if ($score >= 80) {
            return 'B';
        }
        if ($score >= 70) {
            return 'C';
        }
        if ($score >= 60) {
            return 'D';
        }

        return 'F';
    }

    /**
     * Property Test: Performance metrics must be consistent across calculations
     */
    #[Test]
    public function test_performance_metrics_consistency()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runPerformanceConsistencyTest();
        }
    }

    private function runPerformanceConsistencyTest(): void
    {
        // Arrange: Create employee with fixed performance data
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        // Create consistent attendance data
        $workingDays = 22;
        $presentDays = 20;
        $lateDays = 3;

        for ($day = 0; $day < $presentDays; $day++) {
            Attendance::create([
                'user_id' => $employee->id,
                'date' => now()->startOfMonth()->addDays($day),
                'check_in' => now()->setTime(9, $day < $lateDays ? 15 : 0), // Late for first few days
                'check_out' => now()->setTime(17, 0),
                'total_hours' => 8 * 60,
                'is_late' => $day < $lateDays,
                'late_minutes' => $day < $lateDays ? 15 : 0,
                'status' => 'present',
                'work_from' => 'office',
            ]);
        }

        // Act: Calculate performance multiple times
        for ($calc = 0; $calc < 3; $calc++) {
            $response = $this->postJson('/hr/appreciations/calculate-performance', [
                'month' => now()->format('Y-m'),
            ]);
            $response->assertStatus(200);
        }

        // Property: Multiple calculations should produce identical results
        $performances = EmployeePerformance::where('user_id', $employee->id)
            ->where('month', now()->format('Y-m'))
            ->get();

        // Should have only one performance record (not duplicated)
        $this->assertCount(1, $performances, 'Should have exactly one performance record');

        $performance = $performances->first();

        // Verify consistency of calculated values
        $expectedAttendancePercentage = round(($presentDays / $workingDays) * 100, 2);

        $this->assertEquals($expectedAttendancePercentage, $performance->attendance_percentage);
        $this->assertEquals($lateDays, $performance->late_count);
        $this->assertEquals($workingDays, $performance->total_working_days);
        $this->assertEquals($presentDays, $performance->present_days);

        // Clean up for next iteration
        Attendance::where('user_id', $employee->id)->delete();
        $performance->delete();
        $employee->delete();
    }
}
