<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\User;
use App\Models\WorkSite;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class MultiSiteAttendanceTest extends FinanceAuditTestCase
{
    private function site(float $lat, array $extra = []): WorkSite
    {
        return WorkSite::create($extra + ['name' => "موقع {$lat}", 'lat' => $lat, 'lng' => 31.4700, 'radius' => 100]);
    }

    private function punch(string $way, float $lat)
    {
        return $this->postJson("/hr/attendance/check-{$way}", ['location' => 'x', 'lat' => $lat, 'lng' => 31.4700]);
    }

    private function foreignSite(): WorkSite
    {
        $tenant = \App\Models\Tenant::create(['name' => 'other', 'slug' => 'o'.uniqid()])->id;
        $site = $this->site(31.0);
        $site->forceFill(['tenant_id' => $tenant])->saveQuietly();

        return $site;
    }

    public function test_check_in_passes_inside_any_assigned_site_and_fails_outside_all(): void
    {
        $this->site(30.2);
        $extra = $this->site(30.1);
        $this->admin->update(['work_site_id' => $this->site(30.0)->id]);
        $this->admin->extraWorkSites()->attach($extra);

        // 30.2 موقع للشركة لكنه غير محدد للموظف
        $this->punch('in', 30.2)->assertUnprocessable()->assertJsonValidationErrors('error');
        $this->assertSame(0, AttendanceLog::count());
        $this->punch('in', 30.1)->assertOk();
        $this->punch('out', 30.2)->assertUnprocessable();
        $this->punch('out', 30.0)->assertOk();

        // الموقع الإضافي لا يُحذف وعليه موظف
        $this->delete("/hr/work-sites/{$extra->id}")->assertSessionHas('error');
        $this->assertModelExists($extra);
        $this->get('/hr/work-sites')->assertInertia(fn (AssertableInertia $p) => $p->where('sites.1.employees_count', 1));
    }

    public function test_employee_form_saves_extra_sites_of_the_same_company_only(): void
    {
        $primary = $this->site(30.0);
        $extra = $this->site(30.1);
        $user = User::factory()->create(['tenant_id' => $this->tenant, 'status' => 'active', 'role' => 'employee']);
        $data = ['name' => $user->name, 'email' => $user->email, 'role' => 'employee', 'status' => 'active',
            'work_site_id' => $primary->id, 'extra_work_site_ids' => [$primary->id, $extra->id],
            'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => User::MARITAL_STATUSES[0], 'gender' => 'male'];

        $this->put("/hr/employees/{$user->id}", $data)->assertSessionHasNoErrors();
        $this->assertSame([$extra->id], $user->extraWorkSites()->pluck('work_sites.id')->all());

        $this->put("/hr/employees/{$user->id}", ['extra_work_site_ids' => [$this->foreignSite()->id]] + $data)
            ->assertSessionHasErrors('extra_work_site_ids.0');
        $this->put("/hr/employees/{$user->id}", ['extra_work_site_ids' => []] + $data)->assertSessionHasNoErrors();
        $this->assertSame(0, $user->extraWorkSites()->count());
    }

    public function test_manual_attendance_keeps_multiple_locations(): void
    {
        $site = $this->site(30.0);
        $locations = [['label' => $site->name, 'work_site_id' => $site->id], ['label' => 'مورد الرخام', 'work_site_id' => null]];
        $data = ['user_id' => $this->admin->id, 'date' => now()->toDateString(), 'check_in' => '09:00'];

        $this->post('/hr/attendance', $data + ['locations' => $locations])->assertSessionHasNoErrors();
        $attendance = Attendance::sole();
        $this->assertEquals($locations, $attendance->locations);
        $this->get("/hr/attendance/{$attendance->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('attendance.locations.1.label', 'مورد الرخام'));

        $this->put("/hr/attendance/{$attendance->id}", ['locations' => [['label' => 'x', 'work_site_id' => $this->foreignSite()->id]]])
            ->assertSessionHasErrors('locations.0.work_site_id');
        $this->put("/hr/attendance/{$attendance->id}", ['locations' => array_fill(0, 11, ['label' => 'x'])])->assertSessionHasErrors('locations');
        // طلب لا يرسل المواقع لا يمسحها
        $this->put("/hr/attendance/{$attendance->id}", ['notes' => 'n'])->assertSessionHasNoErrors();
        $this->assertCount(2, $attendance->fresh()->locations);
        $this->putJson("/hr/attendance/{$attendance->id}", ['locations' => []])->assertOk();
        $this->assertSame([], $attendance->fresh()->locations);
    }
}
