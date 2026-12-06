<?php

namespace App\Observers;

use App\Models\Finance\Invoice;
use App\Services\Dashboard\DashboardEventFeedRecorder;

/**
 * Timeline matches legacy: invoice rows reflect creation (not every edit).
 */
final class DashboardEventFeedInvoiceObserver
{
    public function __construct(
        private readonly DashboardEventFeedRecorder $recorder
    ) {}

    public function created(Invoice $invoice): void
    {
        $this->recorder->recordInvoiceCreated($invoice);
    }
}
