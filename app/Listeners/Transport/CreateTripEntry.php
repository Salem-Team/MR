<?php

namespace App\Listeners\Transport;

use App\Events\Transport\TripCreated;
use App\Services\Finance\JournalEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreateTripEntry implements ShouldQueue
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
     * Handle the event: create and post journal entry for trip cost (double-entry, ledger updated).
     */
    public function handle(TripCreated $event): void
    {
        $trip = $event->trip;
        if ($trip->cost <= 0) {
            return;
        }

        try {
            $entry = $this->journalEntryService->createFromTrip($trip);
            $userId = $trip->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Exception $e) {
            \Log::error('Failed to create/post journal entry from trip: '.$e->getMessage(), [
                'trip_id' => $trip->id,
            ]);
            throw $e;
        }
    }
}
