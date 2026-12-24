<?php

namespace App\Listeners\Finance;

use App\Events\Finance\InvoiceCreated;
use App\Services\Finance\AutoEntryService;
use Illuminate\Queue\InteractsWithQueue;

class CreateInvoiceEntry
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
    public function handle(InvoiceCreated $event): void
    {
        $this->autoEntryService->createEntryFromInvoice($event->invoice);
    }
}
