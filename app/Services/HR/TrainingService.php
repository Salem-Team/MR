<?php

namespace App\Services\HR;

use App\Models\Finance\Budget;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\TrainingNomination;
use App\Models\User;
use App\Services\Finance\AutoPostingService;
use Illuminate\Support\Facades\DB;

/** اعتماد الترشيح يحجز تكلفته من موازنة التدريب المعتمدة ويرفعها مصروفاً للحسابات. */
class TrainingService extends AutoPostingService
{
    /** يعيد رسالة الخطأ، أو null عند النجاح. */
    public function approve(TrainingNomination $nomination, User $actor): ?string
    {
        return DB::transaction(function () use ($nomination, $actor) {
            $row = TrainingNomination::query()->lockForUpdate()->findOrFail($nomination->id);
            $course = $row->course;
            if ($row->status !== 'pending' || ! $course) {
                return 'تم البت في الترشيح';
            }

            $expense = null;
            if ($course->cost_per_person > 0) {
                // القفل على الموازنات يمنع اعتمادين متزامنين من تجاوزها
                $budgets = Budget::query()->trainingFor($course->starts_on)->lockForUpdate()->get();
                if ($budgets->isEmpty()) {
                    return 'لا توجد موازنة تدريب معتمدة من الحسابات لتاريخ الدورة';
                }
                foreach ($budgets as $budget) {
                    if ($course->cost_per_person > $budget->remaining()) {
                        return 'تكلفة الترشيح أكبر من المتبقي في موازنة التدريب '.($budget->quarter ? "للربع {$budget->quarter}" : 'السنوية');
                    }
                }
                $expense = Expense::create([
                    'category' => 'تدريب',
                    'description' => "دورة «{$course->title}» - {$row->user?->name}",
                    'amount' => $course->cost_per_person,
                    'status' => 'pending',
                    'expense_date' => $course->starts_on,
                    'fiscal_period_id' => FiscalPeriod::getPeriodForDate($course->starts_on)?->id,
                    'account_id' => $this->accountOrCreate($actor->tenant_id, 'expenses', Budget::TRAINING_ACCOUNT, 'مصروف التدريب')->id,
                    'cost_center_id' => $row->user?->default_cost_center_id,
                    'department_id' => $row->user?->department_id,
                    'created_by' => $actor->id,
                ]);
            }
            $row->update([
                'status' => 'approved', 'decided_by' => $actor->id, 'decided_at' => now(),
                'rejection_reason' => null, 'expense_id' => $expense?->id,
            ]);

            return null;
        });
    }

    /** رفض المعلَّق، أو إلغاء المعتمد ما دامت الحسابات لم تعتمد مصروفه. */
    public function reject(TrainingNomination $nomination, User $actor, string $reason): ?string
    {
        return DB::transaction(function () use ($nomination, $actor, $reason) {
            $row = TrainingNomination::query()->lockForUpdate()->findOrFail($nomination->id);
            if ($row->status === 'rejected') {
                return 'تم البت في الترشيح';
            }
            $expense = $row->expense_id ? Expense::query()->lockForUpdate()->find($row->expense_id) : null;
            if ($expense && in_array($expense->status, Expense::LEDGER_STATUSES, true)) {
                return 'الحسابات اعتمدت مصروف هذا الترشيح، فلا يُلغى إلا بعد إلغاء المصروف';
            }
            $expense?->delete();
            $row->update([
                'status' => 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(),
                'rejection_reason' => $reason, 'expense_id' => null,
            ]);

            return null;
        });
    }
}
