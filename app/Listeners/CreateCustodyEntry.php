<?php

namespace App\Listeners;

use App\Events\CustodyApproved;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\LedgerGuard;
use Illuminate\Queue\InteractsWithQueue;

class CreateCustodyEntry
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

        LedgerGuard::run(function () use ($custody) {
            $entry = $this->journalEntryService->createFromCustody($custody);
            $this->journalEntryService->postEntry($entry, auth()->id() ?? $custody->admin_approved_by ?? $custody->created_by ?? 1);
        }, $custody->tenant_id);
    }
}
