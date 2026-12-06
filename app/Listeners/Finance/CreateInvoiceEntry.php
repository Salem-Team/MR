<?php

namespace App\Listeners\Finance;

use App\Events\Finance\InvoiceCreated;
use App\Services\Finance\AutoEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreateInvoiceEntry implements ShouldQueue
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
