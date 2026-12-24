<?php

namespace App\Listeners\Finance;

use App\Events\Finance\PaymentReceived;
use App\Services\Finance\AutoEntryService;
use Illuminate\Queue\InteractsWithQueue;

class CreatePaymentEntry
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
    public function handle(PaymentReceived $event): void
    {
        $this->autoEntryService->createEntryFromPayment($event->payment);
    }
}
