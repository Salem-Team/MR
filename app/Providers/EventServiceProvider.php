<?php

namespace App\Providers;

use App\Events\CreditNoteApplied;
use App\Events\CustodyApproved;
use App\Events\Finance\ExpenseApproved;
use App\Events\Finance\InvoiceCreated;
use App\Events\Finance\PaymentReceived;
use App\Events\Finance\PayrollCreated;
use App\Events\Finance\PeriodClosed;
use App\Events\Transport\TripCreated;
use App\Listeners\CreateCreditNoteEntry;
use App\Listeners\CreateCustodyEntry;
use App\Listeners\Finance\CreateExpenseEntry;
use App\Listeners\Finance\CreateInvoiceEntry;
use App\Listeners\Finance\CreatePaymentEntry;
use App\Listeners\Finance\CreatePayrollEntry;
use App\Listeners\Finance\UpdateAccountBalances;
use App\Listeners\NotifyCustodyAssignee;
use App\Listeners\Transport\CreateTripEntry;
use App\Models\CalendarEvent;
use App\Models\ClientDocument;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Notifications\Events\NotificationSent;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Login::class => [
            \App\Listeners\LogSuccessfulLogin::class,
        ],
        Failed::class => [
            \App\Listeners\LogFailedLogin::class,
        ],
        InvoiceCreated::class => [
            CreateInvoiceEntry::class,
        ],
        PaymentReceived::class => [
            CreatePaymentEntry::class,
        ],
        ExpenseApproved::class => [
            CreateExpenseEntry::class,
        ],
        PayrollCreated::class => [
            CreatePayrollEntry::class,
        ],
        TripCreated::class => [
            CreateTripEntry::class,
        ],
        PeriodClosed::class => [
            UpdateAccountBalances::class,
        ],
        CustodyApproved::class => [
            CreateCustodyEntry::class,
            NotifyCustodyAssignee::class,
        ],
        CreditNoteApplied::class => [
            CreateCreditNoteEntry::class,
        ],
        NotificationSent::class => [
            \App\Listeners\BroadcastNotificationSent::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        CalendarEvent::deleted(function (CalendarEvent $event): void {
            ClientDocument::query()
                ->where('calendar_event_id', $event->id)
                ->update(['calendar_event_id' => null]);
        });
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
