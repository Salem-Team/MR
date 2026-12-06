<?php

use App\Models\Attendance;
use App\Models\AttendanceLog;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $attendances = Attendance::whereNotNull('check_in')->get();

        foreach ($attendances as $attendance) {
            if (AttendanceLog::where('user_id', $attendance->user_id)->where('date', $attendance->date)->exists()) {
                continue;
            }

            $date = Carbon::parse($attendance->date);
            $checkInAt = $date->copy()->setTimeFromTimeString($attendance->check_in);

            $lat = $attendance->check_in_lat ?? null;
            $lng = $attendance->check_in_lng ?? null;
            if ($lat === null && $lng === null && $attendance->check_in_location && preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', trim($attendance->check_in_location), $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
            }

            $checkOutAt = null;
            $outLat = null;
            $outLng = null;
            if ($attendance->check_out) {
                $checkOutAt = $date->copy()->setTimeFromTimeString($attendance->check_out);
                $outLat = $attendance->check_out_lat;
                $outLng = $attendance->check_out_lng;
                if ($outLat === null && $outLng === null && $attendance->check_out_location && preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', trim($attendance->check_out_location), $m)) {
                    $outLat = (float) $m[1];
                    $outLng = (float) $m[2];
                }
            }

            AttendanceLog::create([
                'user_id' => $attendance->user_id,
                'date' => $attendance->date,
                'check_in_at' => $checkInAt,
                'check_out_at' => $checkOutAt,
                'check_in_lat' => $lat,
                'check_in_lng' => $lng,
                'check_out_lat' => $outLat,
                'check_out_lng' => $outLng,
                'work_from' => $attendance->work_from ?? 'office',
                'notes' => $attendance->notes,
            ]);
        }
    }

    public function down(): void
    {
        // لا نمسح الـ logs عند الـ rollback لأنها قد تكون مضافة بعد الترحيل
    }
};
