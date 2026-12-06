<?php

namespace App\Observers;

use App\Models\Finance\Payment;
use App\Services\Dashboard\DashboardEventFeedRecorder;

final class DashboardEventFeedPaymentObserver
{
    public function __construct(
        private readonly DashboardEventFeedRecorder $recorder
    ) {}

    public function saved(Payment $payment): void
    {
        if (! $payment->wasRecentlyCreated) {
            $watched = ['status', 'amount', 'payment_date', 'invoice_id', 'client_id', 'payment_method'];
            if (! $payment->wasChanged($watched)) {
                return;
            }
        }

        $this->recorder->recordPayment($payment);
    }
}
