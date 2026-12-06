<?php

namespace App\Listeners;

use App\Events\CustodyApproved;
use App\Services\Finance\JournalEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

class CreateCustodyEntry implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        protected JournalEntryService $journalEntryService
    ) {}

    public function handle(CustodyApproved $event): void
    {
        $custody = $event->custody;

        if ($custody->journalEntries()->exists()) {
            return;
        }

        try {
            $entry = $this->journalEntryService->createFromCustody($custody);
            $userId = auth()->id() ?? $custody->admin_approved_by ?? $custody->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Throwable $e) {
            Log::error('Failed to create journal entry from custody: '.$e->getMessage(), [
                'custody_id' => $custody->id,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
