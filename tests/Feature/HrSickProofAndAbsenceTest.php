<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\ModuleSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrSickProofAndAbsenceTest extends FinanceAuditTestCase
{
    private User $employee;

    private User $hr;

    private LeaveType $annual;

    private LeaveType $sick;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-07-15 12:00:00');
        Storage::fake('public');
        $basic = ['hr.leaves.view', 'hr.leaves.create', 'hr.leaves.edit', 'hr.attendance.checkin'];
        $this->employee = $this->userWith($basic);
        $this->hr = $this->userWith([...$basic, 'hr.leaves.view_all', 'hr.leaves.approve']);
        $this->annual = LeaveType::create(['name' => 'Annual X', 'max_days_per_year' => 21]);
        $this->sick = LeaveType::create(['name' => 'Sick X', 'max_days_per_year' => 30, 'requires_attachment' => true]);
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000, 'joining_date' => '2026-07-13']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function request(LeaveType $type, array $extra = []): array
    {
        return $extra + ['leave_type_id' => $type->id, 'start_date' => '2026-07-14', 'end_date' => '2026-07-14'];
    }

    public function test_sick_leave_needs_a_file_and_other_types_need_no_reason(): void
    {
        $this->actingAs($this->employee)->post('/hr/leaves', $this->request($this->sick, ['reason' => 'flu']))
            ->assertSessionHasErrors('attachment');
        $this->assertSame(0, Leave::count());

        $this->actingAs($this->employee)->post('/hr/leaves', $this->request($this->annual))->assertSessionHasNoErrors();
        $leave = Leave::sole();

        // تحويل النوع لمرضي بلا ملف مرفوض، وبملف يُقبل
        $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", ['leave_type_id' => $this->sick->id])
            ->assertSessionHasErrors('attachment');
        $this->assertSame($this->annual->id, (int) $leave->fresh()->leave_type_id);

        $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", [
            'leave_type_id' => $this->sick->id, 'attachment' => UploadedFile::fake()->create('rx.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($leave->fresh()->attachment);
    }

    public function test_approved_leave_turns_absence_into_leave_and_recalculates_pending_salary(): void
    {
        ModuleSetting::set('hr.deduct_absence', true);
        $absence = Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $this->employee->id, 'date' => '2026-07-14', 'status' => 'absent']);
        Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $this->employee->id, 'date' => '2026-07-13', 'check_in' => '09:00:00', 'status' => 'present']);

        $payroll = app(PayrollCalculationService::class);
        $salary = new Salary(['user_id' => $this->employee->id, 'year' => 2026, 'month' => 7, 'status' => 'pending']);
        $payroll->applyToSalary($salary, $payroll->calculateForUser($this->employee->id, 2026, 7));
        $salary->save();
        $this->assertGreaterThan(0, (float) $salary->deductions);

        // HR يفتح الفورم من صف الغياب ويقدم عن الموظف
        $this->actingAs($this->hr)->get("/hr/leaves/create?attendance={$absence->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('date', '2026-07-14')->where('employee.id', $this->employee->id));
        $this->actingAs($this->hr)->post('/hr/leaves', $this->request($this->annual, ['user_id' => $this->employee->id]))->assertSessionHasNoErrors();
        $leave = Leave::sole();
        $this->assertSame($this->employee->id, (int) $leave->user_id);
        $this->assertSame('absent', $absence->fresh()->status);

        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/approve")->assertSessionHasNoErrors();

        $this->assertSame('on_leave', $absence->fresh()->status);
        $this->assertSame(0.0, (float) $salary->fresh()->deductions);
    }

    public function test_employee_cannot_file_for_someone_else(): void
    {
        $this->actingAs($this->employee)->post('/hr/leaves', $this->request($this->annual, ['user_id' => $this->hr->id]))->assertForbidden();
    }
}
