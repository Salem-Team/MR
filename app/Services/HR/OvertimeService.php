<?php

namespace App\Services\HR;

use App\Models\Attendance;
use App\Models\ModuleSetting;
use App\Models\OvertimeRequest;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OvertimeService
{
    /**
     * يجمع إضافي الشهر من الحضور. إعادة التشغيل تحدّث الطلبات المعلقة التي لم يوافق عليها المدير فقط.
     *
     * @return list<OvertimeRequest> الطلبات الجديدة
     */
    public function generate(int $tenantId, int $year, int $month): array
    {
        return DB::transaction(function () use ($tenantId, $year, $month) {
            // بالساعة: ساعاته كلها مدفوعة في الراتب الأساسي، فالإضافي يدفعها مرتين
            $users = User::where('tenant_id', $tenantId)->where('pay_type', '!=', 'hourly')->get()->keyBy('id');
            $minutes = Attendance::whereIn('user_id', $users->keys())
                ->inMonth($year, $month)->withOvertime()
                ->groupBy('user_id')->selectRaw('user_id, SUM(overtime_minutes) as total')
                ->pluck('total', 'user_id');

            $existing = OvertimeRequest::whereIn('user_id', $users->keys())->where('year', $year)->where('month', $month)
                ->lockForUpdate()->get()->keyBy('user_id');
            $open = fn (OvertimeRequest $r) => $r->status === 'pending' && $r->manager_approved_at === null;
            $existing->filter(fn ($r) => $open($r) && ! $minutes->has($r->user_id))->each->delete();

            $created = [];
            foreach ($minutes as $userId => $total) {
                $row = $existing->get($userId);
                if ($row && ! $open($row)) {
                    continue;
                }
                $rate = $this->hourRate($users[$userId], $year, $month);
                $values = ['minutes' => (int) $total, 'hour_rate' => round($rate, 2), 'amount' => round($total / 60 * $rate, 2)];
                if ($row) {
                    $row->update($values);

                    continue;
                }
                $created[] = OvertimeRequest::create($values + [
                    'tenant_id' => $tenantId, 'user_id' => $userId, 'year' => $year, 'month' => $month, 'status' => 'pending',
                ]);
            }

            return $created;
        });
    }

    /** سعر الساعة من الإعدادات، وإلا: الراتب / مقسوم الأيام / ساعات الوردية (8 بلا وردية). */
    public function hourRate(User $user, int $year, int $month): float
    {
        $rate = (float) ModuleSetting::get('hr.basic_hour_rate');
        if ($rate > 0) {
            return $rate;
        }
        $shiftMinutes = (int) $user->currentShift(Carbon::create($year, $month, 1)->endOfMonth())?->duration_minutes;
        $dayHours = ($shiftMinutes ?: 480) / 60;
        if ($user->pay_type === 'daily') {
            return (float) $user->salary / $dayHours;
        }
        $base = Salary::where('user_id', $user->id)->where('year', $year)->where('month', $month)->value('base_salary')
            ?? $user->salary;

        return (float) $base / max(1, (int) ModuleSetting::get('hr.salary_day_divisor', 30)) / $dayHours;
    }
}
