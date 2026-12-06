<?php

namespace App\Listeners\Finance;

use App\Events\Finance\PayrollCreated;
use App\Services\Finance\JournalEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreatePayrollEntry implements ShouldQueue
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

        try {
            $this->createPayrollEntry($event->salary);
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from payroll: '.$e->getMessage(), [
                'salary_id' => $event->salary->id,
            ]);
        }
    }

    protected function createPayrollEntry(\App\Models\Salary $salary): void
    {
        if ($salary->journalEntries()->exists()) {
            return;
        }
        $entry = $this->journalEntryService->createFromPayroll($salary);
        $userId = auth()->id() ?? $salary->processed_by ?? 1;
        $this->journalEntryService->postEntry($entry, $userId);
    }
}
