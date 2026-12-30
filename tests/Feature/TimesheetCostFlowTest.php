<?php

namespace Tests\Feature;

use App\Models\Finance\CostCenter;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Salary;
use App\Models\Tenant;
use App\Models\Timesheet;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** ساعات المشاريع هي ما يوزع الراتب على مراكز التكلفة، فاعتمادها ليس بيد صاحبها. */
class TimesheetCostFlowTest extends TestCase
{
    private int $tenant;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        $this->project = Project::create(['tenant_id' => $this->tenant, 'name' => 'فيلا', 'code' => 'V1', 'start_date' => now()]);
    }

    private function user(array $slugs, array $attrs = []): User
    {
        $role = Role::create(['name' => uniqid('r'), 'slug' => uniqid('r'), 'is_active' => true, 'tenant_id' => $this->tenant]);
        $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create($attrs + ['status' => 'active', 'tenant_id' => $this->tenant, 'role' => $role->slug]);
        $user->syncRoles([$role->id]);

        return $user;
    }

    private function payload(array $over = []): array
    {
        return $over + ['project_id' => $this->project->id, 'date' => now()->toDateString(), 'start_time' => '09:00', 'end_time' => '17:30', 'hours' => null, 'status' => 'pending'];
    }

    private const OWN = ['work.timesheets.view', 'work.timesheets.create', 'work.timesheets.edit'];

    #[Test]
    public function hours_are_computed_and_owner_cannot_self_approve(): void
    {
        $u = $this->user(self::OWN);
        $this->actingAs($u)->post('/work/timesheet', $this->payload(['status' => 'approved']))->assertSessionHasErrors('status');
        $this->post('/work/timesheet', $this->payload())->assertSessionHasNoErrors();
        $sheet = Timesheet::firstOrFail();
        $this->assertEqualsWithDelta(8.5, (float) $sheet->hours, 0.001);

        $this->post("/work/timesheet/{$sheet->id}/approve")->assertForbidden();
        $this->post('/work/timesheet', $this->payload(['end_time' => null]))->assertSessionHasErrors('hours');
        $this->post('/work/timesheet', $this->payload(['start_time' => null]))->assertSessionHasErrors('start_time');
        $this->post('/work/timesheet', $this->payload(['start_time' => null, 'end_time' => null, 'hours' => 6]))->assertSessionHasNoErrors();
        $this->get('/work/timesheet/'.Timesheet::latest('id')->value('id'))->assertInertia(fn (Assert $p) => $p->where('timesheet.start_time', null)->where('timesheet.hours', fn ($h) => (float) $h === 6.0));
        $night = Timesheet::create(['tenant_id' => $this->tenant, 'user_id' => $u->id, 'date' => now(), 'start_time' => '22:00', 'end_time' => '02:00']);
        $this->assertEqualsWithDelta(4, (float) $night->hours, 0.001);
    }

    #[Test]
    public function direct_manager_approves_and_strangers_see_nothing(): void
    {
        $boss = $this->user(['work.timesheets.view']);
        $u = $this->user(self::OWN, ['manager_id' => $boss->id]);
        $sheet = Timesheet::create($this->payload(['tenant_id' => $this->tenant, 'user_id' => $u->id]));

        $stranger = $this->user(self::OWN);
        $this->actingAs($stranger)->get("/work/timesheet/{$sheet->id}")->assertForbidden();
        $this->put("/work/timesheet/{$sheet->id}", $this->payload())->assertForbidden();
        $this->post("/work/timesheet/{$sheet->id}/approve")->assertForbidden();

        $this->actingAs($boss)->get('/work/timesheet')->assertInertia(fn (Assert $p) => $p->has('timesheets.data', 1));
        $this->post("/work/timesheet/{$sheet->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $sheet->fresh()->status);

        // تعديل المعتمد يعيده للاعتماد
        $this->actingAs($u)->put("/work/timesheet/{$sheet->id}", $this->payload(['hours' => 3]))->assertSessionHasNoErrors();
        $this->assertSame('pending', $sheet->fresh()->status);
        $this->assertNull($sheet->fresh()->approved_by);
    }

    #[Test]
    public function salary_page_shows_expected_split_and_paid_month_is_locked(): void
    {
        $hr = $this->user([...self::OWN, 'work.timesheets.approve', 'work.timesheets.delete', 'hr.salaries.view', 'hr.salaries.view_all']);
        $u = $this->user([]);
        $sheet = Timesheet::create($this->payload(['tenant_id' => $this->tenant, 'user_id' => $u->id]));
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $u->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 1000 * (8 * collect(\Carbon\CarbonPeriod::create(now()->startOfMonth(), now()->endOfMonth()))->reject(fn ($d) => $d->isFriday() || $d->isSaturday())->count()), 'status' => 'pending', 'processed_by' => $hr->id]);

        $this->actingAs($hr)->get("/hr/salaries/{$salary->id}")->assertInertia(fn (Assert $p) => $p->where('cost_split.rows.0.name', null));
        $this->post("/work/timesheet/{$sheet->id}/approve")->assertSessionHas('success');
        $this->get("/hr/salaries/{$salary->id}")->assertInertia(fn (Assert $p) => $p
            ->where('cost_split.posted', false)
            ->where('cost_split.rows.0.name', CostCenter::find(CostCenter::idForProject($this->project->id))->name)
            ->where('cost_split.rows.0.amount', 8500));

        Salary::withoutEvents(fn () => $salary->update(['status' => 'paid']));
        $this->put("/work/timesheet/{$sheet->id}", $this->payload(['hours' => 1]))->assertSessionHas('error');
        $this->delete("/work/timesheet/{$sheet->id}")->assertSessionHas('error');
        $this->assertSame('approved', $sheet->fresh()->status);
    }
}
