<?php

namespace App\Console\Commands;

use App\Models\Salary;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * إنشاء سجلات رواتب شهرية من مرتب الموظف وسكيما/احتساب المرتبات (حضور، سلف، إلخ).
 * يُشغَّل يدوياً أو عبر الجدولة بعد انتهاء الشهر.
 */
class GenerateMonthlySalariesCommand extends Command
{
    protected $signature = 'hr:generate-monthly-salaries
                            {--year= : سنة الرواتب (افتراضي: الشهر السابق)}
                            {--month= : شهر الرواتب 1-12 (افتراضي: الشهر السابق)}
                            {--dry-run : عرض من سيُنشأ دون حفظ}
                            {--force : إعادة احتساب إن وُجد سجل لنفس الموظف/الشهر (يحدّث السجل)}';

    protected $description = 'Generate pending salary records for active employees (from profile salary + payroll schema) for a given month.';

    public function handle(PayrollCalculationService $payroll): int
    {
        $year = $this->option('year') !== null && $this->option('year') !== ''
            ? (int) $this->option('year')
            : (int) now()->subMonth()->year;
        $month = $this->option('month') !== null && $this->option('month') !== ''
            ? (int) $this->option('month')
            : (int) now()->subMonth()->month;

        if ($month < 1 || $month > 12) {
            $this->error('الشهر يجب أن يكون بين 1 و 12');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $users = User::query()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->where('salary', '>', 0)
                    ->orWhereNotNull('payroll_schema_id')
                    ->orWhere('payroll_mode', 'custom');
            })
            ->orderBy('id')
            ->get();

        $created = 0;
        $skipped = 0;
        $updated = 0;
        $dryShown = 0;

        foreach ($users as $user) {
            $exists = Salary::query()
                ->where('user_id', $user->id)
                ->where('year', $year)
                ->where('month', $month)
                ->first();

            if ($exists && ! $force) {
                $skipped++;

                continue;
            }

            $calculated = $payroll->calculateForUser(
                (int) $user->id,
                $year,
                $month,
                null,
                null,
                null,
                null
            );

            $payload = [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'year' => $year,
                'month' => $month,
                'base_salary' => $calculated['base_salary'],
                'bonuses' => $calculated['bonuses'],
                'deductions' => $calculated['total_deductions'],
                'overtime' => $calculated['overtime'],
                'net_salary' => $calculated['net_salary'],
                'breakdown' => $calculated['breakdown'] ?? [],
                'status' => 'pending',
                'notes' => $exists?->notes ?: 'توليد تلقائي — hr:generate-monthly-salaries',
                'processed_by' => null,
            ];

            if ($dry) {
                $this->line(sprintf(
                    '[dry-run] %s (#%d): صافي %s ج.م',
                    $user->name,
                    $user->id,
                    number_format((float) $calculated['net_salary'], 2)
                ));
                $dryShown++;

                continue;
            }

            try {
                DB::beginTransaction();
                if ($exists && $force) {
                    unset($payload['notes']);
                    $exists->update($payload);
                    $updated++;
                } else {
                    Salary::create($payload);
                    $created++;
                }
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->warn("تخطّي {$user->name} ({$user->id}): {$e->getMessage()}");
                $skipped++;
            }
        }

        $this->info('الفترة: '.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT));
        if ($dry) {
            $this->info("[dry-run] معروض لإنشاء/تحديث: {$dryShown} | تُخطّى: {$skipped}");
        } else {
            $this->info("أُنشئ: {$created} | حُدّث (--force): {$updated} | تُخطّى: {$skipped}");
        }

        return self::SUCCESS;
    }
}
