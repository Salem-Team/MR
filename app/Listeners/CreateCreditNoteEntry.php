<?php

namespace App\Listeners;

use App\Events\CreditNoteApplied;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\LedgerGuard;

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

        LedgerGuard::run(function () use ($creditNote) {
            $entry = $this->journalEntryService->createFromCreditNote($creditNote);
            $this->journalEntryService->postEntry($entry, auth()->id() ?? $creditNote->approved_by ?? $creditNote->created_by ?? 1);
        }, $creditNote->tenant_id);
    }
}
