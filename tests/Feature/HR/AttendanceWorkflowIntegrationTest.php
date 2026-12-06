<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Integration Test: Attendance Tracking Workflow
 *
 * Tests the complete attendance tracking workflow including check-in/out,
 * corrections, approvals, and reporting
 */
class AttendanceWorkflowIntegrationTest extends TestCase
{
    protected $admin;

    protected $hrManager;

    protected $employee;

    protected $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Create users
        $this->admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);

        $this->hrManager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'HRM001',
        ]);

        $this->employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP001',
        ]);

        // Create shift and assign to employee
        $this->shift = Shift::factory()->create([
            'name' => 'Regular Shift',
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_duration_minutes' => 60,
            'total_duration' => 8 * 60,
        ]);

        EmployeeShift::create([
            'user_id' => $this->employee->id,
            'shift_id' => $this->shift->id,
            'effective_from' => Carbon::now()->subDays(30),
            'effective_to' => Carbon::now()->addDays(30),
        ]);
    }

    /**
     * Test complete daily attendance workflow
     */
    #[Test]
    public function test_complete_daily_attendance_workflow()
    {
        // Step 1: Employee checks in
        Auth::login($this->employee);

        $checkInResponse = $this->postJson('/hr/attendance/check-in', [
            'work_from' => 'office',
            'notes' => 'Starting work for the day',
            'location' => 'Main Office',
        ]);

        $checkInResponse->assertStatus(200);

        // Verify attendance record created
        $attendance = Attendance::where('user_id', $this->employee->id)
            ->whereDate('date', Carbon::today())
            ->first();

        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_in);
        $this->assertNotNull($attendance->check_in_ip);
        $this->assertEquals('office', $attendance->work_from);
        $this->assertEquals('Starting work for the day', $attendance->notes);

        // Step 2: Simulate work day passing
        $attendance->update([
            'check_in' => Carbon::today()->setTime(9, 15), // 15 minutes late
        ]);

        // Step 3: Employee checks out
        $checkOutResponse = $this->postJson('/hr/attendance/check-out', [
            'notes' => 'Ending work for the day',
        ]);

        $checkOutResponse->assertStatus(200);

        // Verify attendance updated
        $attendance->refresh();
        $this->assertNotNull($attendance->check_out);
        $this->assertNotNull($attendance->check_out_ip);
        $this->assertGreaterThan(0, $attendance->total_hours);
        $this->assertTrue($attendance->is_late);
        $this->assertEquals(15, $attendance->late_minutes);

        // Step 4: Verify calculations
        $this->assertEquals('present', $attendance->status);
        $this->assertGreaterThan(0, $attendance->total_hours);
    }

    /**
     * Test attendance correction request workflow
     */
    #[Test]
    public function test_attendance_correction_request_workflow()
    {
        // Step 1: Create existing attendance with issues
        Auth::login($this->admin);

        $attendance = Attendance::create([
            'user_id' => $this->employee->id,
            'date' => Carbon::yesterday(),
            'check_in' => Carbon::yesterday()->setTime(9, 0),
            'check_out' => null, // Missing check-out
            'status' => 'partial',
            'work_from' => 'office',
        ]);

        // Step 2: Employee submits correction request
        Auth::login($this->employee);

        $correctionResponse = $this->postJson('/hr/attendance/correction-request', [
            'attendance_id' => $attendance->id,
            'requested_check_out_time' => Carbon::yesterday()->setTime(17, 30)->format('H:i:s'),
            'reason' => 'Forgot to check out, worked until 5:30 PM',
            'supporting_details' => 'Was in meeting with client until 5:30 PM',
        ]);

        $correctionResponse->assertStatus(201);

        // Verify correction request created
        $correctionRequest = AttendanceRequest::where('attendance_id', $attendance->id)->first();
        $this->assertNotNull($correctionRequest);
        $this->assertEquals('pending', $correctionRequest->status);
        $this->assertEquals($this->employee->id, $correctionRequest->requested_by);

        // Step 3: HR Manager reviews and approves correction
        Auth::login($this->hrManager);

        $approveResponse = $this->postJson("/hr/attendance/correction-request/{$correctionRequest->id}/approve", [
            'approval_notes' => 'Verified with client meeting records',
        ]);

        $approveResponse->assertStatus(200);

        // Verify correction applied
        $correctionRequest->refresh();
        $attendance->refresh();

        $this->assertEquals('approved', $correctionRequest->status);
        $this->assertEquals($this->hrManager->id, $correctionRequest->approved_by);
        $this->assertNotNull($correctionRequest->approved_at);

        // Verify attendance updated
        $this->assertNotNull($attendance->check_out);
        $this->assertEquals('present', $attendance->status);
        $this->assertGreaterThan(0, $attendance->total_hours);
    }

    /**
     * Test manual attendance entry workflow
     */
    #[Test]
    public function test_manual_attendance_entry_workflow()
    {
        // Step 1: HR Manager creates manual attendance entry
        Auth::login($this->hrManager);

        $manualEntryResponse = $this->postJson('/hr/attendance', [
            'user_id' => $this->employee->id,
            'date' => Carbon::yesterday()->format('Y-m-d'),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'work_from' => 'remote',
            'status' => 'present',
            'notes' => 'Manual entry - employee worked from home',
            'reason_for_manual_entry' => 'System was down, employee confirmed work hours',
        ]);

        $manualEntryResponse->assertStatus(201);

        // Verify manual attendance created
        $attendance = Attendance::where('user_id', $this->employee->id)
            ->whereDate('date', Carbon::yesterday())
            ->first();

        $this->assertNotNull($attendance);
        $this->assertEquals('remote', $attendance->work_from);
        $this->assertEquals('present', $attendance->status);
        $this->assertGreaterThan(0, $attendance->total_hours);
        $this->assertTrue($attendance->is_manual_entry);
        $this->assertEquals($this->hrManager->id, $attendance->created_by);
    }

    /**
     * Test bulk attendance operations workflow
     */
    #[Test]
    public function test_bulk_attendance_operations_workflow()
    {
        // Step 1: Create multiple employees
        $employees = User::factory()->count(5)->create(['role' => 'employee']);

        // Assign shift to all employees
        foreach ($employees as $employee) {
            EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $this->shift->id,
                'effective_from' => Carbon::now()->subDays(30),
                'effective_to' => Carbon::now()->addDays(30),
            ]);
        }

        // Step 2: Admin creates bulk attendance entries
        Auth::login($this->admin);

        $bulkEntryResponse = $this->postJson('/hr/attendance/bulk', [
            'date' => Carbon::yesterday()->format('Y-m-d'),
            'entries' => $employees->map(function ($employee, $index) {
                return [
                    'user_id' => $employee->id,
                    'check_in' => '09:'.str_pad($index * 5, 2, '0', STR_PAD_LEFT).':00',
                    'check_out' => '17:'.str_pad($index * 5, 2, '0', STR_PAD_LEFT).':00',
                    'work_from' => 'office',
                    'status' => 'present',
                ];
            })->toArray(),
        ]);

        $bulkEntryResponse->assertStatus(200);

        // Verify all attendance records created
        foreach ($employees as $employee) {
            $attendance = Attendance::where('user_id', $employee->id)
                ->whereDate('date', Carbon::yesterday())
                ->first();

            $this->assertNotNull($attendance);
            $this->assertEquals('present', $attendance->status);
            $this->assertGreaterThan(0, $attendance->total_hours);
        }
    }

    /**
     * Test attendance reporting workflow
     */
    #[Test]
    public function test_attendance_reporting_workflow()
    {
        // Step 1: Create attendance data for reporting
        Auth::login($this->admin);

        $employees = User::factory()->count(3)->create(['role' => 'employee']);
        $dates = collect(range(1, 10))->map(fn ($day) => Carbon::now()->startOfMonth()->addDays($day - 1));

        foreach ($employees as $employeeIndex => $employee) {
            foreach ($dates as $dateIndex => $date) {
                // Skip weekends
                if ($date->isWeekend()) {
                    continue;
                }

                $status = match ($employeeIndex % 3) {
                    0 => 'present',
                    1 => $dateIndex % 4 === 0 ? 'absent' : 'present', // 25% absent
                    2 => $dateIndex % 5 === 0 ? 'late' : 'present'    // 20% late
                };

                Attendance::create([
                    'user_id' => $employee->id,
                    'date' => $date,
                    'check_in' => $status !== 'absent' ? $date->copy()->setTime(9, $status === 'late' ? 30 : 0) : null,
                    'check_out' => $status !== 'absent' ? $date->copy()->setTime(17, 0) : null,
                    'total_hours' => $status !== 'absent' ? (8 * 60) : 0,
                    'is_late' => $status === 'late',
                    'late_minutes' => $status === 'late' ? 30 : 0,
                    'status' => $status === 'late' ? 'present' : $status,
                    'work_from' => 'office',
                ]);
            }
        }

        // Step 2: Generate attendance reports
        $monthlyReportResponse = $this->getJson('/hr/attendance/reports/monthly?'.http_build_query([
            'month' => Carbon::now()->format('Y-m'),
            'department_id' => null,
        ]));

        $monthlyReportResponse->assertStatus(200);
        $monthlyData = $monthlyReportResponse->json('data');

        $this->assertArrayHasKey('summary', $monthlyData);
        $this->assertArrayHasKey('employee_details', $monthlyData);
        $this->assertGreaterThan(0, $monthlyData['summary']['total_employees']);

        // Step 3: Generate individual employee report
        $employee = $employees->first();
        $individualReportResponse = $this->getJson("/hr/attendance/reports/employee/{$employee->id}?".http_build_query([
            'start_date' => Carbon::now()->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::now()->endOfMonth()->format('Y-m-d'),
        ]));

        $individualReportResponse->assertStatus(200);
        $individualData = $individualReportResponse->json('data');

        $this->assertArrayHasKey('employee', $individualData);
        $this->assertArrayHasKey('attendance_summary', $individualData);
        $this->assertArrayHasKey('daily_records', $individualData);
        $this->assertEquals($employee->id, $individualData['employee']['id']);

        // Step 4: Export attendance data
        $exportResponse = $this->getJson('/hr/attendance/export?'.http_build_query([
            'format' => 'csv',
            'month' => Carbon::now()->format('Y-m'),
            'include_summary' => true,
        ]));

        $exportResponse->assertStatus(200);
        $exportResponse->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    /**
     * Test attendance anomaly detection workflow
     */
    #[Test]
    public function test_attendance_anomaly_detection_workflow()
    {
        // Step 1: Create attendance records with anomalies
        Auth::login($this->admin);

        $anomalies = [
            // Missing check-out
            [
                'date' => Carbon::yesterday(),
                'check_in' => Carbon::yesterday()->setTime(9, 0),
                'check_out' => null,
                'status' => 'partial',
            ],
            // Very late check-in
            [
                'date' => Carbon::yesterday()->subDay(),
                'check_in' => Carbon::yesterday()->subDay()->setTime(12, 0),
                'check_out' => Carbon::yesterday()->subDay()->setTime(17, 0),
                'status' => 'present',
                'is_late' => true,
                'late_minutes' => 180,
            ],
            // Very long work day
            [
                'date' => Carbon::yesterday()->subDays(2),
                'check_in' => Carbon::yesterday()->subDays(2)->setTime(7, 0),
                'check_out' => Carbon::yesterday()->subDays(2)->setTime(23, 0),
                'status' => 'present',
                'total_hours' => 16 * 60,
            ],
        ];

        foreach ($anomalies as $anomaly) {
            Attendance::create(array_merge([
                'user_id' => $this->employee->id,
                'work_from' => 'office',
            ], $anomaly));
        }

        // Step 2: Run anomaly detection
        $anomalyResponse = $this->getJson('/hr/attendance/anomalies?'.http_build_query([
            'start_date' => Carbon::now()->subWeek()->format('Y-m-d'),
            'end_date' => Carbon::now()->format('Y-m-d'),
        ]));

        $anomalyResponse->assertStatus(200);
        $anomalyData = $anomalyResponse->json('data');

        $this->assertArrayHasKey('missing_checkout', $anomalyData);
        $this->assertArrayHasKey('excessive_late', $anomalyData);
        $this->assertArrayHasKey('excessive_hours', $anomalyData);

        $this->assertGreaterThan(0, count($anomalyData['missing_checkout']));
        $this->assertGreaterThan(0, count($anomalyData['excessive_late']));
        $this->assertGreaterThan(0, count($anomalyData['excessive_hours']));

        // Step 3: HR Manager reviews and takes action
        Auth::login($this->hrManager);

        $partialAttendance = Attendance::where('status', 'partial')->first();

        $resolveAnomalyResponse = $this->postJson("/hr/attendance/{$partialAttendance->id}/resolve-anomaly", [
            'action' => 'mark_complete',
            'check_out' => '17:00:00',
            'resolution_notes' => 'Verified with employee - forgot to check out',
        ]);

        $resolveAnomalyResponse->assertStatus(200);

        $partialAttendance->refresh();
        $this->assertEquals('present', $partialAttendance->status);
        $this->assertNotNull($partialAttendance->check_out);
    }
}
