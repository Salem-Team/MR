<?php

namespace Tests\Feature\HR;

use App\Models\DailyWorkSite;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSite;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class DailyWorkSiteTest extends FinanceAuditTestCase
{
    private function site(float $lat): WorkSite
    {
        return WorkSite::create(['name' => "موقع {$lat}", 'lat' => $lat, 'lng' => 31.47, 'radius' => 100]);
    }

    private function punch(string $way, float $lat)
    {
        return $this->postJson("/hr/attendance/check-{$way}", ['location' => 'x', 'lat' => $lat, 'lng' => 31.47]);
    }

    private function assign(int $user, int $site, ?string $date = null)
    {
        return $this->post('/hr/work-sites/daily', ['user_id' => $user, 'work_site_id' => $site, 'date' => $date ?? today()->toDateString()]);
    }

    public function test_assigned_site_is_the_only_one_accepted_that_day(): void
    {
        $permanent = $this->site(30.0);
        $assigned = $this->site(30.1);
        $this->admin->update(['work_site_id' => $permanent->id]);

        $this->assign($this->admin->id, $permanent->id)->assertSessionHasNoErrors();
        $this->assign($this->admin->id, $assigned->id)->assertSessionHasNoErrors();
        $this->assertSame(1, DailyWorkSite::count());

        $this->punch('in', 30.0)->assertUnprocessable()->assertJsonValidationErrors('error');
        $this->punch('in', 30.1)->assertOk();
        $this->punch('out', 30.0)->assertUnprocessable();
        $this->punch('out', 30.1)->assertOk();
        $this->get('/hr/attendance')->assertInertia(fn (AssertableInertia $p) => $p->where('todayWorkSite', $assigned->name));

        // لا يُحذف موقع عليه تحديد قادم
        $this->delete("/hr/work-sites/{$assigned->id}")->assertSessionHas('error');
        $this->delete('/hr/work-sites/daily/'.DailyWorkSite::sole()->id)->assertSessionHas('success');
        $this->punch('in', 30.0)->assertOk();
    }

    public function test_other_days_keep_the_permanent_sites(): void
    {
        $this->admin->update(['work_site_id' => $this->site(30.0)->id]);
        $this->assign($this->admin->id, $this->site(30.1)->id, today()->addDay()->toDateString())->assertSessionHasNoErrors();

        $this->punch('in', 30.1)->assertUnprocessable();
        $this->punch('in', 30.0)->assertOk();
    }

    public function test_other_company_employee_or_site_and_past_dates_are_rejected(): void
    {
        $site = $this->site(30.0);
        $tenant = Tenant::create(['name' => 'other', 'slug' => 'o'.uniqid()])->id;
        $foreignSite = $this->site(31.0);
        $foreignSite->forceFill(['tenant_id' => $tenant])->saveQuietly();
        $foreignUser = User::factory()->create(['tenant_id' => $tenant, 'status' => 'active', 'role' => 'employee']);

        $this->assign($this->admin->id, $foreignSite->id)->assertSessionHasErrors('work_site_id');
        $this->assign($foreignUser->id, $site->id)->assertSessionHasErrors('user_id');
        $this->assign($this->admin->id, $site->id, today()->subDay()->toDateString())->assertSessionHasErrors('date');
        $this->assertSame(0, DailyWorkSite::withoutTenantScope()->count());
    }

    public function test_managing_needs_the_work_sites_permission(): void
    {
        $site = $this->site(30.0);
        $user = User::factory()->create(['tenant_id' => $this->tenant, 'status' => 'active', 'role' => 'employee']);

        $this->actingAs($user)->postJson('/hr/work-sites/daily', ['user_id' => $user->id, 'work_site_id' => $site->id, 'date' => today()->toDateString()])->assertForbidden();
        $this->assertSame(0, DailyWorkSite::withoutTenantScope()->count());
    }
}
