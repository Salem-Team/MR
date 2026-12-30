<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Finance\Budget;
use App\Models\Finance\Expense;
use App\Models\Penalty;
use App\Models\PenaltyType;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\TrainingCourse;
use App\Models\TrainingNomination;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrTrainingAndPenaltiesTest extends FinanceAuditTestCase
{
    private function user(array $attributes = [], array $slugs = []): User
    {
        $user = User::factory()->create($attributes + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000]);
        if ($slugs) {
            $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
            $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
            $user->syncRoles([$role->id]);
            $user->clearPermissionSlugsCache();
        }

        return $user;
    }

    private function course(float $cost): TrainingCourse
    {
        $this->actingAs($this->admin)->post('/hr/training', ['title' => 'سلامة', 'starts_on' => now()->toDateString(), 'cost_per_person' => $cost, 'status' => 'open'])
            ->assertSessionHasNoErrors();

        return TrainingCourse::latest('id')->firstOrFail();
    }

    private function nominate(User $by, TrainingCourse $course, User $who): TrainingNomination
    {
        $this->actingAs($by)->post("/hr/training/{$course->id}/nominations", ['user_ids' => [$who->id]])->assertSessionHasNoErrors();

        return TrainingNomination::where('user_id', $who->id)->firstOrFail();
    }

    public function test_managers_see_courses_and_nominate_only_their_team(): void
    {
        $manager = $this->user();
        $mine = $this->user(['manager_id' => $manager->id]);
        $other = $this->user();
        $course = $this->course(0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $manager->id]);

        $this->actingAs($other)->getJson('/hr/training')->assertForbidden();
        $this->actingAs($manager)->get('/hr/training')->assertInertia(fn (AssertableInertia $p) => $p->has('courses.data', 1)->where('auth.user.has_team', true));
        $this->post("/hr/training/{$course->id}/nominations", ['user_ids' => [$other->id]])->assertSessionHasErrors('user_ids.0');
        $row = $this->nominate($manager, $course, $mine);
        $this->postJson("/hr/training/nominations/{$row->id}/approve")->assertForbidden();
        $this->postJson('/hr/training', [])->assertForbidden();

        // دورة مجانية لا تحتاج موازنة ولا مصروفاً
        $this->actingAs($this->admin)->post("/hr/training/nominations/{$row->id}/approve")->assertSessionHas('success');
        $this->assertNull($row->fresh()->expense_id);
    }

    public function test_cost_stays_within_the_budget_accounts_approved(): void
    {
        $this->fundCash();
        $course = $this->course(600);
        [$a, $b] = [$this->nominate($this->admin, $course, $this->user()), $this->nominate($this->admin, $course, $this->user())];

        $this->post("/hr/training/nominations/{$a->id}/approve")->assertSessionHas('error');
        $this->post('/finance/budgets', ['type' => 'training', 'year' => now()->year, 'amount' => 1000])->assertSessionHasNoErrors();
        $budget = Budget::where('type', 'training')->firstOrFail();
        $this->post("/hr/training/nominations/{$a->id}/approve")->assertSessionHas('error'); // مسودة
        $this->post("/finance/budgets/{$budget->id}/approve");
        $this->post("/hr/training/nominations/{$a->id}/approve")->assertSessionHas('success');
        $this->assertSame(400.0, $budget->fresh()->remaining());
        $this->post("/hr/training/nominations/{$b->id}/approve")->assertSessionHas('error');
        $this->assertSame('pending', $b->fresh()->status);

        // المصروف يصل الدفاتر عند اعتماد الحسابات، ولا يُحسب مرتين
        $expense = Expense::findOrFail($a->fresh()->expense_id);
        $this->assertSame('pending', $expense->status);
        $expense->update(['status' => 'approved']);
        $this->assertSame(600.0, $budget->fresh()->actual());
        $this->assertSame(400.0, $budget->fresh()->remaining());
        $this->post("/hr/training/nominations/{$a->id}/reject", ['rejection_reason' => 'x'])->assertSessionHas('error');

        // إلغاء المصروف ثم الترشيح يعيد المبلغ للموازنة
        $expense->update(['status' => 'pending']);
        $this->post("/hr/training/nominations/{$a->id}/reject", ['rejection_reason' => 'x'])->assertSessionHas('success');
        $this->assertSoftDeleted($expense);
        $this->assertSame(1000.0, $budget->fresh()->remaining());
        $this->post("/hr/training/nominations/{$b->id}/approve")->assertSessionHas('success');
    }

    public function test_penalty_shows_in_the_employee_record_and_its_deduction_needs_approval(): void
    {
        $employee = $this->user();
        $this->post('/hr/penalties/types', ['name' => 'خصم تأخير', 'default_deduction' => 200, 'is_active' => true])->assertSessionHasNoErrors();
        $type = PenaltyType::where('name', 'خصم تأخير')->firstOrFail();
        $penalty = fn (array $extra = []) => $extra + ['user_id' => $employee->id, 'penalty_type_id' => $type->id, 'penalty_date' => now()->toDateString(), 'reason' => 'تأخير متكرر'];
        Salary::create(['tenant_id' => $this->tenant, 'user_id' => $employee->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 3000, 'net_salary' => 3000, 'status' => 'approved', 'processed_by' => $this->admin->id]);

        $this->post('/hr/penalties', $penalty(['deduction' => 200]))->assertSessionHasNoErrors();
        $row = Penalty::firstOrFail();
        // راتب الشهر معتمد: الخصم على الشهر التالي
        $next = now()->startOfMonth()->addMonth();
        $this->assertSame([$next->month, $next->year, 'pending'], [$row->adjustment->month, $row->adjustment->year, $row->adjustment->status]);
        $this->get("/hr/employees/{$employee->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('penalties.0.type', 'خصم تأخير')->where('penalties.0.deduction', 200)->has('performance.performance_score'));

        // من لا يرى الرواتب يسجل عقوبة بلا خصم ولا يرى المبلغ
        $hr = $this->user([], ['hr.penalties.view', 'hr.penalties.manage']);
        $this->actingAs($hr)->post('/hr/penalties', $penalty(['deduction' => 50]))->assertSessionHasErrors('deduction');
        $this->post('/hr/penalties', $penalty(['user_id' => $hr->id]))->assertSessionHasErrors('user_id');
        $this->get('/hr/penalties')->assertInertia(fn (AssertableInertia $p) => $p->where('penalties.data.0.deduction', null)->where('penalties.data.0.deduction_status', 'pending'));
        $this->actingAs($employee)->getJson('/hr/penalties')->assertForbidden();

        $this->actingAs($this->admin)->delete("/hr/penalties/types/{$type->id}")->assertSessionHas('error');
        $this->delete("/hr/penalties/{$row->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($row);
        $this->assertSame('rejected', SalaryAdjustmentRequest::firstOrFail()->status);

        $this->post('/hr/penalties', $penalty(['deduction' => 100]));
        $approved = Penalty::latest('id')->firstOrFail();
        $approved->adjustment->update(['status' => 'approved']);
        $this->delete("/hr/penalties/{$approved->id}")->assertSessionHas('error');
    }

    public function test_deleted_records_can_be_restored_from_the_trash(): void
    {
        foreach (['clients', 'projects', 'contracts', 'tasks', 'employees', 'employee-documents', 'departments', 'designations', 'work-sites', 'training',
            'penalties', 'kpis', 'branches', 'warehouses', 'items', 'suppliers'] as $type) {
            $this->get("/system/trash?type={$type}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('type', $type));
            $this->post("/system/trash/{$type}/999999/restore")->assertNotFound();
        }
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'status' => 'prospect']);
        $project = Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => 'P-T1', 'status' => 'planning', 'start_date' => now()]);
        $project->delete();
        $client->delete();

        $this->get('/system/trash?type=projects')->assertInertia(fn (AssertableInertia $p) => $p->where('rows.data.0.id', $project->id));
        $this->post("/system/trash/projects/{$project->id}/restore")->assertSessionHas('error'); // عميله محذوف
        $this->assertSoftDeleted($project);
        $this->post("/system/trash/clients/{$client->id}/restore")->assertSessionHas('success');
        $this->post("/system/trash/projects/{$project->id}/restore")->assertSessionHas('success');
        $this->assertNotSoftDeleted($project);

        // إذن السلة وحده لا يكفي: يلزم حذف النوع نفسه
        $project->delete();
        $user = $this->user([], ['settings.trash.restore', 'hr.departments.delete']);
        $this->actingAs($user)->get('/system/trash')->assertInertia(fn (AssertableInertia $p) => $p->has('types', 1));
        $this->postJson("/system/trash/projects/{$project->id}/restore")->assertForbidden();
        $this->actingAs($this->user())->getJson('/system/trash')->assertForbidden();
    }
}
