<?php

namespace App\Listeners\Finance;

use App\Events\Finance\ExpenseApproved;
use App\Services\Finance\AutoEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreateExpenseEntry implements ShouldQueue
{
    use InteractsWithQueue;

    protected AutoEntryService $autoEntryService;

    /**
     * Create the event listener.
     */
    public function __construct(AutoEntryService $autoEntryService)
    {
        $this->autoEntryService = $autoEntryService;
    }

    /**
     * Handle the event.
     */
    public function handle(ExpenseApproved $event): void
    {
        $this->autoEntryService->createEntryFromExpense($event->expense);
    }
}
