<?php

namespace Tests\Feature\HR;

use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ShiftDurationCalculationsPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_shift_duration_calculation_accuracy_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runShiftDurationCalculationIteration($iteration);
        }
    }

    private function runShiftDurationCalculationIteration(int $iteration)
    {
        // Test regular day shifts
        $this->test_regular_day_shift_calculations();

        // Test overnight shifts
        $this->test_overnight_shift_calculations();

        // Test shifts with breaks
        $this->test_shift_with_break_calculations();

        // Test edge cases
        $this->test_edge_case_calculations();

        // Test working hours calculations
        $this->test_working_hours_calculations();
    }

    private function test_regular_day_shift_calculations()
    {
        // Generate random day shift times
        $startHour = $this->faker->numberBetween(6, 14); // 6 AM to 2 PM
        $endHour = $this->faker->numberBetween($startHour + 4, 22); // At least 4 hours later, max 10 PM

        $startTime = sprintf('%02d:%02d:00', $startHour, $this->faker->numberBetween(0, 59));
        $endTime = sprintf('%02d:%02d:00', $endHour, $this->faker->numberBetween(0, 59));

        // Calculate expected duration manually
        $start = Carbon::parse($startTime);
        $end = Carbon::parse($endTime);
        $expectedDuration = $start->diffInMinutes($end);

        $shift = Shift::factory()->create([
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $expectedDuration, // Set the expected duration
            'shift_type' => 'regular',
        ]);

        // Test model calculation method
        $calculatedDuration = $shift->calculateDurationMinutes();

        $this->assertEquals($expectedDuration, $calculatedDuration,
            "Regular shift duration calculation should be accurate for {$startTime} to {$endTime}");

        // Test that duration_minutes field matches calculated duration
        $this->assertEquals($expectedDuration, $shift->duration_minutes,
            'Stored duration should match calculated duration');

        // Test overnight detection (should be false for day shifts)
        $this->assertFalse($shift->isOvernightShift(),
            'Day shift should not be detected as overnight');

        $shift->forceDelete();
    }

    private function test_overnight_shift_calculations()
    {
        // Generate overnight shift times with guaranteed reasonable duration
        $startHour = $this->faker->numberBetween(20, 23); // 8 PM to 11 PM
        $endHour = $this->faker->numberBetween(6, 8); // 6 AM to 8 AM next day

        $startTime = sprintf('%02d:00:00', $startHour); // Use exact hour for predictability
        $endTime = sprintf('%02d:00:00', $endHour);

        // Calculate expected duration manually (overnight)
        $start = Carbon::parse($startTime);
        $end = Carbon::parse($endTime)->addDay(); // Add day for overnight
        $expectedDuration = $start->diffInMinutes($end);

        $shift = Shift::factory()->create([
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $expectedDuration, // Set the expected duration
            'shift_type' => 'night',
        ]);

        // Test model calculation method
        $calculatedDuration = $shift->calculateDurationMinutes();

        $this->assertEquals($expectedDuration, $calculatedDuration,
            "Overnight shift duration calculation should be accurate for {$startTime} to {$endTime}");

        // Test overnight detection (should be true)
        $this->assertTrue($shift->isOvernightShift(),
            'Overnight shift should be detected correctly');

        // Verify duration is reasonable for overnight shift (7-12 hours)
        $this->assertGreaterThanOrEqual(420, $calculatedDuration, // At least 7 hours
            'Overnight shift should be at least 7 hours');
        $this->assertLessThanOrEqual(720, $calculatedDuration, // At most 12 hours
            'Overnight shift should be at most 12 hours');

        $shift->forceDelete();
    }

    private function test_shift_with_break_calculations()
    {
        // Generate shift with break times
        $startHour = $this->faker->numberBetween(8, 12);
        $endHour = $this->faker->numberBetween($startHour + 6, 18);
        $breakStartHour = $this->faker->numberBetween($startHour + 2, $endHour - 2);
        $breakEndHour = $breakStartHour + 1; // 1 hour break

        $startTime = sprintf('%02d:00:00', $startHour);
        $endTime = sprintf('%02d:00:00', $endHour);
        $breakStartTime = sprintf('%02d:00:00', $breakStartHour);
        $breakEndTime = sprintf('%02d:00:00', $breakEndHour);

        // Calculate expected durations
        $start = Carbon::parse($startTime);
        $end = Carbon::parse($endTime);
        $breakStart = Carbon::parse($breakStartTime);
        $breakEnd = Carbon::parse($breakEndTime);

        $expectedShiftDuration = $start->diffInMinutes($end);
        $expectedBreakDuration = $breakStart->diffInMinutes($breakEnd);
        $expectedNetWorkingMinutes = $expectedShiftDuration - $expectedBreakDuration;

        $shift = Shift::factory()->create([
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $expectedShiftDuration,
            'break_start_time' => $breakStartTime,
            'break_end_time' => $breakEndTime,
            'break_duration_minutes' => $expectedBreakDuration,
            'shift_type' => 'regular',
        ]);

        // Test shift duration calculation
        $calculatedShiftDuration = $shift->calculateDurationMinutes();
        $this->assertEquals($expectedShiftDuration, $calculatedShiftDuration,
            'Shift duration calculation should be accurate');

        // Test break duration calculation
        $calculatedBreakDuration = $shift->calculateBreakDurationMinutes();
        $this->assertEquals($expectedBreakDuration, $calculatedBreakDuration,
            'Break duration calculation should be accurate');

        // Test net working minutes
        $this->assertEquals($expectedNetWorkingMinutes, $shift->net_working_minutes,
            'Net working minutes should exclude break time');

        // Test total working hours
        $expectedWorkingHours = round($expectedNetWorkingMinutes / 60, 2);
        $this->assertEquals($expectedWorkingHours, $shift->total_working_hours,
            'Total working hours should be calculated correctly');

        $shift->forceDelete();
    }

    private function test_edge_case_calculations()
    {
        // Test midnight start/end times
        $midnightShift = Shift::factory()->create([
            'start_time' => '00:00:00',
            'end_time' => '08:00:00',
            'shift_type' => 'night',
        ]);

        $this->assertEquals(480, $midnightShift->calculateDurationMinutes(),
            'Midnight to 8 AM should be 8 hours (480 minutes)');

        // Test same start and end time (should be 24 hours for overnight, 0 for day)
        $sameTimeShift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '09:00:00',
            'shift_type' => 'regular',
        ]);

        $this->assertEquals(0, $sameTimeShift->calculateDurationMinutes(),
            'Same start and end time should be 0 minutes for regular shift');

        // Test 23:59 to 00:01 (overnight)
        $shortOvernightShift = Shift::factory()->create([
            'start_time' => '23:59:00',
            'end_time' => '00:01:00',
            'shift_type' => 'night',
        ]);

        $this->assertEquals(2, $shortOvernightShift->calculateDurationMinutes(),
            '23:59 to 00:01 should be 2 minutes');

        // Test break spanning midnight (edge case)
        $overnightBreakShift = Shift::factory()->create([
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'break_start_time' => '23:30:00',
            'break_end_time' => '00:30:00',
            'shift_type' => 'night',
        ]);

        $this->assertEquals(60, $overnightBreakShift->calculateBreakDurationMinutes(),
            'Overnight break should be calculated correctly');

        $midnightShift->forceDelete();
        $sameTimeShift->forceDelete();
        $shortOvernightShift->forceDelete();
        $overnightBreakShift->forceDelete();
    }

    private function test_working_hours_calculations()
    {
        // Test various working hour scenarios
        $scenarios = [
            // 8-hour day shift with 1-hour break = 7 working hours
            [
                'start' => '09:00:00',
                'end' => '17:00:00',
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
                'expected_hours' => 7.0,
            ],
            // 12-hour night shift with 2-hour break = 10 working hours
            [
                'start' => '19:00:00',
                'end' => '07:00:00',
                'break_start' => '01:00:00',
                'break_end' => '03:00:00',
                'expected_hours' => 10.0,
            ],
            // 6-hour shift with 30-minute break = 5.5 working hours
            [
                'start' => '14:00:00',
                'end' => '20:00:00',
                'break_start' => '17:00:00',
                'break_end' => '17:30:00',
                'expected_hours' => 5.5,
            ],
        ];

        foreach ($scenarios as $index => $scenario) {
            $shift = Shift::factory()->create([
                'start_time' => $scenario['start'],
                'end_time' => $scenario['end'],
                'break_start_time' => $scenario['break_start'],
                'break_end_time' => $scenario['break_end'],
                'shift_type' => strpos($scenario['start'], '19:') === 0 ? 'night' : 'regular',
            ]);

            // Calculate durations
            $shiftDuration = $shift->calculateDurationMinutes();
            $breakDuration = $shift->calculateBreakDurationMinutes();

            // Update the shift with calculated values
            $shift->update([
                'duration_minutes' => $shiftDuration,
                'break_duration_minutes' => $breakDuration,
            ]);

            $shift->refresh();

            $this->assertEquals($scenario['expected_hours'], $shift->total_working_hours,
                "Scenario {$index}: Working hours should be {$scenario['expected_hours']}");

            $shift->forceDelete();
        }
    }

    public function test_shift_without_breaks()
    {
        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => null,
            'break_end_time' => null,
            'break_duration_minutes' => 0,
            'shift_type' => 'regular',
        ]);

        $this->assertEquals(0, $shift->calculateBreakDurationMinutes(),
            'Shift without breaks should have 0 break duration');

        $this->assertEquals(480, $shift->calculateDurationMinutes(),
            '8-hour shift should be 480 minutes');

        $shift->update(['duration_minutes' => $shift->calculateDurationMinutes()]);
        $shift->refresh();

        $this->assertEquals(8.0, $shift->total_working_hours,
            '8-hour shift without breaks should have 8 working hours');
    }

    public function test_partial_break_times()
    {
        // Only break start time
        $shift1 = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => '12:00:00',
            'break_end_time' => null,
            'shift_type' => 'regular',
        ]);

        $this->assertEquals(0, $shift1->calculateBreakDurationMinutes(),
            'Shift with only break start time should have 0 break duration');

        // Only break end time
        $shift2 = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => null,
            'break_end_time' => '13:00:00',
            'shift_type' => 'regular',
        ]);

        $this->assertEquals(0, $shift2->calculateBreakDurationMinutes(),
            'Shift with only break end time should have 0 break duration');

        $shift1->forceDelete();
        $shift2->forceDelete();
    }

    public function test_working_days_functionality()
    {
        $workingDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

        $shift = Shift::factory()->create([
            'working_days' => $workingDays,
        ]);

        // Test working day checks
        foreach ($workingDays as $day) {
            $this->assertTrue($shift->isWorkingDay($day),
                "Should recognize {$day} as working day");
        }

        // Test non-working days
        $this->assertFalse($shift->isWorkingDay('saturday'),
            'Should not recognize saturday as working day');
        $this->assertFalse($shift->isWorkingDay('sunday'),
            'Should not recognize sunday as working day');

        // Test formatted working days
        $this->assertStringContainsString('Monday', $shift->formatted_working_days,
            'Formatted working days should contain capitalized day names');

        $shift->forceDelete();
    }

    public function test_duration_calculation_consistency()
    {
        $shift = Shift::factory()->create([
            'start_time' => '10:30:00',
            'end_time' => '18:45:00',
            'break_start_time' => '14:00:00',
            'break_end_time' => '14:30:00',
            'shift_type' => 'regular',
        ]);

        // Calculate multiple times to ensure consistency
        $duration1 = $shift->calculateDurationMinutes();
        $duration2 = $shift->calculateDurationMinutes();
        $duration3 = $shift->calculateDurationMinutes();

        $this->assertEquals($duration1, $duration2,
            'Duration calculation should be consistent');
        $this->assertEquals($duration2, $duration3,
            'Duration calculation should be consistent');

        // Same for break duration
        $breakDuration1 = $shift->calculateBreakDurationMinutes();
        $breakDuration2 = $shift->calculateBreakDurationMinutes();

        $this->assertEquals($breakDuration1, $breakDuration2,
            'Break duration calculation should be consistent');

        $shift->forceDelete();
    }
}
