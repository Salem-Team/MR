<?php

namespace App\Listeners\Finance;

use App\Events\Finance\ExpenseApproved;
use App\Events\Finance\InvoiceCreated;
use App\Events\Finance\PaymentReceived;
use App\Events\Finance\PeriodClosed;
use App\Services\Finance\AccountBalanceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class UpdateAccountBalances implements ShouldQueue
{
    use InteractsWithQueue;

    protected AccountBalanceService $accountBalanceService;

    /**
     * Create the event listener.
     */
    public function __construct(AccountBalanceService $accountBalanceService)
    {
        $this->accountBalanceService = $accountBalanceService;
    }

    /**
     * Handle the period closed event.
     */
    public function handle(PeriodClosed $event): void
    {
        $this->accountBalanceService->recalculatePeriodBalances($event->period);
    }

    /**
     * Handle invoice created event
     */
    public function handleInvoiceCreated(InvoiceCreated $event): void
    {
        // Balances are updated when journal entry is posted
        // This listener can be used for additional balance updates if needed
    }

    /**
     * Handle payment received event
     */
    public function handlePaymentReceived(PaymentReceived $event): void
    {
        // Balances are updated when journal entry is posted
    }

    /**
     * Handle expense approved event
     */
    public function handleExpenseApproved(ExpenseApproved $event): void
    {
        // Balances are updated when journal entry is posted
    }
}
