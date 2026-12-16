<?php

namespace App\Listeners\Finance;

use App\Events\Finance\PaymentReceived;
use App\Services\Finance\AutoEntryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreatePaymentEntry implements ShouldQueue
{
    use InteractsWithQueue;

    /** لا يعمل العامل قبل حفظ الدفعة المسجلة داخل معاملة. */
    public $afterCommit = true;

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
