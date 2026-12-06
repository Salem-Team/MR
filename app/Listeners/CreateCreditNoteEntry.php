<?php

namespace App\Listeners;

use App\Events\CreditNoteApplied;
use App\Services\Finance\JournalEntryService;
use Illuminate\Support\Facades\Log;

class CreateCreditNoteEntry
{
    public function __construct(
        protected JournalEntryService $journalEntryService
    ) {}

    public function handle(CreditNoteApplied $event): void
    {
        $creditNote = $event->creditNote;

        if ($creditNote->journalEntries()->exists()) {
            return;
        }

        try {
            $entry = $this->journalEntryService->createFromCreditNote($creditNote);
            $userId = auth()->id() ?? $creditNote->approved_by ?? $creditNote->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Throwable $e) {
            Log::error('Failed to create journal entry from credit note: '.$e->getMessage(), [
                'credit_note_id' => $creditNote->id,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
