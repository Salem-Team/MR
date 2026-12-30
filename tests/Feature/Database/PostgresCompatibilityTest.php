<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use App\Services\HR\HRService;
use App\Support\PgDump;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostgresCompatibilityTest extends TestCase
{
    public function test_search_ignores_case_on_postgres(): void
    {
        $sql = DB::connection('pgsql')->table('users')->where('name', 'like', '%a%')->where('name', 'not like', '%b%')->toSql();

        $this->assertStringContainsString('"name"::text ilike ?', $sql);
        $this->assertStringContainsString('"name"::text not ilike ?', $sql);
    }

    public function test_late_minutes_are_whole_and_rounded_like_mysql(): void
    {
        $user = User::factory()->create();
        $shift = Shift::factory()->create(['start_time' => '09:00:00', 'end_time' => '17:00:00']);
        EmployeeShift::create(['user_id' => $user->id, 'shift_id' => $shift->id, 'effective_from' => today()->subMonth(), 'is_active' => true]);
        $attendance = new Attendance(['user_id' => $user->id, 'date' => today()]);
        $attendance->check_in = today()->setTime(9, 20, 30);
        $attendance->check_out = '16:49:30';

        $this->assertSame(21, $attendance->detectLateArrival()['late_minutes']);
        $this->assertSame(11, $attendance->detectEarlyLeave()['early_leave_minutes']);
    }

    public function test_monthly_awards_and_attendance_summary_run_on_every_database(): void
    {
        $user = User::factory()->create();
        $type = AwardType::factory()->create();
        Appreciation::factory()->create(['award_type_id' => $type->id, 'user_id' => $user->id, 'award_date' => '2026-03-15', 'value' => 50]);
        Attendance::create(['user_id' => $user->id, 'date' => today()]);
        Attendance::create(['user_id' => $user->id, 'date' => today()->subYear()]);

        $this->assertSame(1, (int) $type->getMonthlyDistribution(2026)[2]['count']);
        $summary = (new \ReflectionMethod(HRService::class, 'getUserAttendanceSummary'))->invoke(app(HRService::class), $user->id);
        $this->assertSame(1, $summary['total_days']);
    }

    public function test_user_email_is_stored_in_lower_case(): void
    {
        $this->assertSame('mixed@case.com', User::factory()->create(['email' => ' Mixed@Case.com '])->fresh()->email);
    }

    public function test_failed_dump_reports_an_error_and_leaves_no_file(): void
    {
        $path = sys_get_temp_dir().'/pgdump-'.uniqid().'/db.sql';

        $this->assertNotNull(PgDump::run(['host' => '127.0.0.1', 'port' => 1, 'username' => 'x', 'password' => 'x', 'database' => 'x'], $path));
        $this->assertFileDoesNotExist($path);
        rmdir(dirname($path));
    }
}
