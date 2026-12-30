<?php

namespace Tests\Feature;

use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrEmployeeProfileFieldsTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['slug' => 'employee'], ['name' => 'employee', 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'موظف جديد', 'email' => 'new@t.test', 'password' => 'password123', 'role' => 'employee', 'status' => 'active',
            'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'married', 'gender' => 'female',
        ];
    }

    private function shift(): Shift
    {
        return Shift::factory()->create(['tenant_id' => $this->tenant, 'is_active' => true]);
    }

    public function test_profile_fields_and_shift_are_required(): void
    {
        $this->shift();
        $required = ['name', 'phone', 'date_of_birth', 'experience_years', 'marital_status', 'gender', 'shift_id'];
        $blank = $this->payload(array_fill_keys($required, null));

        $this->post('/hr/employees', $blank)->assertSessionHasErrors($required);

        $employee = User::factory()->create(['tenant_id' => $this->tenant, 'role' => 'employee']);
        $this->put("/hr/employees/{$employee->id}", $blank)->assertSessionHasErrors($required);
    }

    public function test_changing_shift_keeps_history(): void
    {
        [$a, $b, $c] = [$this->shift(), $this->shift(), $this->shift()];

        $this->post('/hr/employees', $this->payload(['shift_id' => $a->id, 'shift_effective_from' => '2026-01-01']))
            ->assertSessionHasNoErrors();
        $user = User::where('email', 'new@t.test')->firstOrFail();
        $this->assertSame([3, 'married', 'female'], [(int) $user->experience_years, $user->marital_status, $user->gender]);

        $this->put("/hr/employees/{$user->id}", $this->payload(['shift_id' => $b->id, 'shift_effective_from' => '2026-03-01']))
            ->assertSessionHasNoErrors();
        $this->postJson("/hr/shifts/{$c->id}/assign-employee", ['user_id' => $user->id, 'effective_from' => '2026-06-01'])
            ->assertOk();

        $this->assertSame($a->id, $user->currentShift('2026-02-15')?->id);
        $this->assertSame($b->id, $user->currentShift('2026-05-31')?->id);
        $this->assertSame($c->id, $user->currentShift('2026-06-15')?->id);

        $this->postJson("/hr/shifts/{$a->id}/assign-employee", ['user_id' => $user->id, 'effective_from' => '2026-04-01'])
            ->assertUnprocessable();
    }

    public function test_applicants_of_all_openings_are_listed_and_prefill_the_employee_form(): void
    {
        $first = JobApplicant::create(['job_opening_id' => JobOpening::create(['title' => 'a', 'status' => 'open'])->id] + $this->payload());
        JobApplicant::create(['job_opening_id' => JobOpening::create(['title' => 'b', 'status' => 'closed'])->id] + $this->payload());

        $this->get('/hr/recruitment/applicants')->assertOk()->assertInertia(fn ($p) => $p
            ->has('applicants.data', 2)->has('applicants.data.0.opening.title')->has('applicants.data.0.created_at'));

        $this->get("/hr/employees/create?applicant={$first->id}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('prefill.date_of_birth', '1990-01-01')->where('prefill.marital_status', 'married'));
    }
}
