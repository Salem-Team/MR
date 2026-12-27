<?php

namespace App\Listeners\Transport;

use App\Events\Transport\TripCreated;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\LedgerGuard;

/** مع حفظ الرحلة لا في الطابور: تعذّر القيد (نقدية لا تكفي) يوقف الحفظ برسالة بدل رحلة بلا قيد. */
class CreateTripEntry
{
    protected JournalEntryService $journalEntryService;

    /**
     * Create the event listener.
     */
    public function __construct(JournalEntryService $journalEntryService)
    {
        $this->journalEntryService = $journalEntryService;
    }

    /**
     * Handle the event: create and post journal entry for trip cost (double-entry, ledger updated).
     */
    public function handle(TripCreated $event): void
    {
        $trip = $event->trip;
        if ($trip->cost <= 0) {
            return;
        }

        LedgerGuard::run(function () use ($trip) {
            $entry = $this->journalEntryService->createFromTrip($trip);
            $this->journalEntryService->postEntry($entry, $trip->created_by ?? 1);
        }, $trip->tenant_id);
    }
}
