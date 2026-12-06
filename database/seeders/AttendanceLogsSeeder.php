<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * بيانات افتراضية للحضور والجلسات (للتطوير والاختبار).
 * يُنشئ جلسات حضور/انصراف متعددة لموظفين مع إحداثيات للخريطة.
 */
class AttendanceLogsSeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today()->toDateString();
        $users = User::where('status', 'active')->take(5)->get();
        if ($users->isEmpty()) {
            return;
        }

        $coordinates = [
            [30.0444, 31.2357],
            [30.0626, 31.2497],
            [30.0875, 31.2719],
            [30.1000, 31.2000],
            [30.0500, 31.2500],
        ];

        foreach ($users as $index => $user) {
            $lat = $coordinates[$index % count($coordinates)][0];
            $lng = $coordinates[$index % count($coordinates)][1];

            $attendance = Attendance::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'date' => $today,
                ],
                [
                    'status' => 'absent',
                    'work_from' => 'office',
                ]
            );

            $baseTime = Carbon::today()->setHour(8)->setMinute(0);
            $log1 = AttendanceLog::create([
                'user_id' => $user->id,
                'date' => $today,
                'check_in_at' => $baseTime->copy(),
                'check_out_at' => $baseTime->copy()->addHours(4),
                'check_in_lat' => $lat,
                'check_in_lng' => $lng,
                'check_out_lat' => $lat,
                'check_out_lng' => $lng,
                'work_from' => 'office',
                'notes' => 'جلسة صباحية (بيانات افتراضية)',
            ]);

            $log2 = AttendanceLog::create([
                'user_id' => $user->id,
                'date' => $today,
                'check_in_at' => $baseTime->copy()->addHours(5),
                'check_out_at' => $baseTime->copy()->addHours(9),
                'check_in_lat' => $lat + 0.001,
                'check_in_lng' => $lng + 0.001,
                'check_out_lat' => $lat,
                'check_out_lng' => $lng,
                'work_from' => 'office',
                'notes' => 'جلسة مسائية (بيانات افتراضية)',
            ]);

            $attendance->load('user');
            $attendance->recalculateFromLogs();
            $attendance->save();
        }

        $firstUser = $users->first();
        $lat = $coordinates[0][0];
        $lng = $coordinates[0][1];
        AttendanceLog::create([
            'user_id' => $firstUser->id,
            'date' => $today,
            'check_in_at' => now(),
            'check_out_at' => null,
            'check_in_lat' => $lat,
            'check_in_lng' => $lng,
            'work_from' => 'office',
            'notes' => 'جلسة مفتوحة (يظهر على الخريطة)',
        ]);

        $firstUserAttendance = Attendance::where('user_id', $firstUser->id)->whereDate('date', $today)->first();
        if ($firstUserAttendance) {
            $firstUserAttendance->load('user');
            $firstUserAttendance->recalculateFromLogs();
            $firstUserAttendance->save();
        }
    }
}
