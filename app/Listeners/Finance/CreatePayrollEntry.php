<?php

namespace App\Listeners\Finance;

use App\Events\Finance\PayrollCreated;
use App\Models\SalaryAdvanceRequest;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\LedgerGuard;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class CreatePayrollEntry
{
    use InteractsWithQueue;

    protected JournalEntryService $journalEntryService;

    /**
     * Create the event listener.
     */
    public function __construct(JournalEntryService $journalEntryService)
    {
        $this->journalEntryService = $journalEntryService;
    }

    /**
     * Handle the event.
     */
    public function handle(PayrollCreated $event): void
    {
        // Only create entry for paid salaries
        if ($event->salary->status !== 'paid') {
            return;
        }

        $salary = $event->salary;
        if ($salary->journalEntries()->exists()) {
            return;
        }

        // سداد السلفة وقيدها معاً: فشل القيد يلغي السداد
        DB::transaction(function () use ($salary) {
            $advance = $this->repayAdvances($salary);
            LedgerGuard::run(fn () => $this->createPayrollEntry($salary, $advance), $salary->tenant_id);
        });
    }

    /** ما خُصم فعلاً من الراتب كسلفة يسدد السلف المصروفة (الأقدم أولاً)، ويرجع المبلغ المسدد. */
    protected function repayAdvances(\App\Models\Salary $salary): float
    {
        $items = collect($salary->breakdown ?? []);
        $income = (float) $salary->base_salary + (float) $salary->bonuses + (float) $salary->overtime
            + (float) $items->where('type', 'income')->sum('value');
        // لا يُسدَّد أكثر مما اقتُطع فعلياً (الصافي لا ينزل تحت الصفر)
        $left = round(min((float) $items->whereIn('key', \App\Services\HR\PayrollCalculationService::ADVANCE_KEYS)->sum('value'), max(0, $income - (float) $salary->net_salary)), 2);
        $repaid = 0.0;
        if ($left <= 0) {
            return $repaid;
        }

        $advances = SalaryAdvanceRequest::where('user_id', $salary->user_id)->where('status', 'disbursed')
            ->where('remaining_balance', '>', 0)->dueIn((int) $salary->year, (int) $salary->month)->orderBy('id')->lockForUpdate()->get();
        // قسط كل سلفة أولاً، وما زاد عن الأقساط يسدد الأقدم
        foreach ([true, false] as $installmentOnly) {
            foreach ($advances as $advance) {
                $cap = $installmentOnly ? $advance->calculateMonthlyDeduction() : $left;
                $part = round(min($cap, $left - $repaid, (float) $advance->remaining_balance), 2);
                if ($part > 0) {
                    $advance->processRepayment($part);
                    $repaid = round($repaid + $part, 2);
                }
            }
        }

        return $repaid;
    }

    protected function createPayrollEntry(\App\Models\Salary $salary, float $advance = 0): void
    {
        $entry = $this->journalEntryService->createFromPayroll($salary, $advance);
        if (! $entry) {
            return;
        }
        $userId = auth()->id() ?? $salary->processed_by ?? 1;
        $this->journalEntryService->postEntry($entry, $userId);
    }
}
