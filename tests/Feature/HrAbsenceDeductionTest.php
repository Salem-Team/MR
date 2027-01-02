<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\ModuleSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrAbsenceDeductionTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-07-15 12:00:00');
        ModuleSetting::set('hr.deduct_absence', true);
    }

    private function employee(array $attributes = [], array $slugs = ['hr.attendance.checkin']): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create($attributes + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000, 'joining_date' => '2026-01-01']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    /** حضور كل أيام العمل (الجمعة والسبت عطلة) من 1 يونيو 2026 ما عدا المستثناة. */
    private function attend(User $user, array $except, string $from = '2026-06-01', string $to = '2026-06-30'): void
    {
        for ($day = Carbon::parse($from); $day->lte(Carbon::parse($to)); $day->addDay()) {
            if ($day->isFriday() || $day->isSaturday() || in_array($day->toDateString(), $except, true)) {
                continue;
            }
            Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'date' => $day->toDateString(), 'check_in' => '09:00:00', 'status' => 'present']);
        }
    }

    private function absence(User $user, int $month = 6): float
    {
        return (float) app(PayrollCalculationService::class)->calculateForUser($user->id, 2026, $month)['deduction_absence'];
    }

    public function test_a_leave_from_the_short_day_when_summer_time_starts_counts_every_day(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Africa/Cairo');
        try {
            Carbon::setTestNow('2026-04-10 12:00:00');
            $user = $this->employee(slugs: ['hr.leaves.view', 'hr.leaves.create', 'hr.leaves.edit']);
            $type = LeaveType::create(['name' => 'u', 'name_ar' => 'بدون أجر', 'max_days_per_year' => 30, 'is_paid' => false, 'is_active' => true]);
            $ask = ['leave_type_id' => $type->id, 'start_date' => '2026-04-24', 'end_date' => '2026-04-26', 'reason' => 'x'];

            $this->actingAs($user)->post(route('hr.leaves.store'), $ask)->assertSessionHasNoErrors();
            $leave = Leave::where('user_id', $user->id)->sole();
            $this->assertSame([3, 3], [$leave->total_days, $leave->calculateTotalDays()]);

            $this->put(route('hr.leaves.update', $leave), ['end_date' => '2026-04-27'] + $ask)->assertSessionHasNoErrors();
            $this->assertSame(4, $leave->refresh()->total_days);

            $leave->forceFill(['status' => 'approved', 'is_paid' => false])->save();
            // 4 أيام × 3000 × 0.0333
            $this->assertSame(399.6, (float) app(PayrollCalculationService::class)->calculateForUser($user->id, 2026, 4)['deduction_leave']);
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function test_an_unpaid_leave_across_months_deducts_each_day_once(): void
    {
        $user = $this->employee();
        $type = LeaveType::create(['name' => 'u', 'name_ar' => 'بدون أجر', 'max_days_per_year' => 90, 'is_paid' => false, 'is_active' => true]);
        $days = fn (int $month) => (int) round((float) app(PayrollCalculationService::class)->calculateForUser($user->id, 2026, $month)['deduction_leave'] / 99.9);
        // من 29 أبريل إلى 3 يونيو: 2 + 31 + 3 = 36 يوماً
        $leave = Leave::create(['user_id' => $user->id, 'leave_type_id' => $type->id, 'start_date' => '2026-04-29', 'end_date' => '2026-06-03', 'total_days' => 36, 'reason' => 'x', 'status' => 'approved', 'is_paid' => false]);
        $this->assertSame([0, 2, 31, 3, 0], array_map($days, [3, 4, 5, 6, 7]));

        $leave->update(['end_date' => '2026-04-30']);
        $this->assertSame([2, 0], array_map($days, [4, 5]));
    }

    public function test_off_by_default_deducts_nothing(): void
    {
        ModuleSetting::query()->where('key', 'hr.deduct_absence')->first()->delete();
        $result = app(PayrollCalculationService::class)->calculateForUser($this->employee()->id, 2026, 6);

        $this->assertSame(0.0, (float) $result['deduction_absence']);
        $this->assertNotContains('deduction_absence', array_column($result['breakdown'], 'key'));
    }

    public function test_two_absent_days_deduct_200(): void
    {
        $user = $this->employee();
        $this->attend($user, ['2026-06-02', '2026-06-03']);
        $result = app(PayrollCalculationService::class)->calculateForUser($user->id, 2026, 6);

        // النسبة المخزنة مقربة لأربع خانات (0.0333)
        $this->assertEqualsWithDelta(200, $result['deduction_absence'], 0.5);
        $this->assertEqualsWithDelta(2800, $result['net_salary'], 0.5);
        $this->assertContains('deduction_absence', array_column($result['breakdown'], 'key'));
    }

    public function test_recalculating_does_not_double_the_absence_deduction(): void
    {
        $user = $this->employee();
        $this->attend($user, ['2026-06-02']);
        $service = app(PayrollCalculationService::class);
        $salary = new \App\Models\Salary(['user_id' => $user->id, 'year' => 2026, 'month' => 6, 'status' => 'pending']);
        $service->applyToSalary($salary, $service->calculateForUser($user->id, 2026, 6));
        $salary->save();
        $again = $service->calculateForUser($user->id, 2026, 6);

        $this->assertSame((float) $salary->deductions, (float) $again['total_deductions']);
        $this->assertSame(0.0, (float) $again['deduction_other']);
    }

    public function test_weekend_holiday_leave_and_attendance_not_counted(): void
    {
        $user = $this->employee();
        $this->attend($user, ['2026-06-02', '2026-06-03', '2026-06-04', '2026-06-07', '2026-06-08']);
        ModuleSetting::set('hr.official_holidays', "2026-06-02\r\n2026-06-03");
        DB::table('leaves')->insert([
            'tenant_id' => $this->tenant, 'user_id' => $user->id, 'leave_type_id' => $this->leaveTypeId(), 'start_date' => '2026-06-04', 'end_date' => '2026-06-07',
            'total_days' => 4, 'status' => 'approved', 'is_paid' => true,
        ]);
        Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'date' => '2026-06-08', 'status' => 'sick_leave']);

        $this->assertSame(0.0, $this->absence($user));
    }

    public function test_days_before_joining_and_today_not_counted(): void
    {
        $user = $this->employee(['joining_date' => '2026-07-12']);

        // 12 و13 و14 يوليو فقط: قبلها قبل التعيين، و15 هو اليوم
        $this->assertEqualsWithDelta(300, $this->absence($user, 7), 0.5);
    }

    public function test_shift_working_days_override_the_weekend(): void
    {
        $user = $this->employee(['joining_date' => '2026-06-28']);
        $shift = \App\Models\Shift::create(['tenant_id' => $this->tenant, 'name' => 's', 'shift_type' => 'morning', 'start_time' => '09:00', 'end_time' => '17:00', 'duration_minutes' => 480, 'working_days' => ['sunday'], 'is_active' => true]);
        $user->shifts()->attach($shift->id, ['effective_from' => '2026-01-01', 'is_active' => true]);

        // الأحد 28 يونيو وحده يوم عمل
        $this->assertEqualsWithDelta(100, $this->absence($user), 0.5);
    }

    public function test_user_without_checkin_permission_is_skipped(): void
    {
        $this->assertSame(0.0, $this->absence($this->employee([], [])));
    }

    public function test_invalid_holiday_line_is_rejected(): void
    {
        $this->actingAs($this->admin)->put('/system/settings/modules/hr', [
            'weekend_days' => ['fri'], 'attendance_edit_days' => 7, 'leave_past_days' => 7, 'salary_day_divisor' => 30,
            'late_grace_minutes' => 0, 'deduct_absence' => true, 'official_holidays' => '2/6/2026',
        ])->assertSessionHasErrors('official_holidays');
    }

    private function leaveTypeId(): int
    {
        return DB::table('leave_types')->insertGetId(['name' => 'l'.uniqid()]);
    }
}
