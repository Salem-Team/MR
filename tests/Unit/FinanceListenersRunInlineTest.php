<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** الإنتاج بلا عامل queue: أي مستمع مالي مؤجَّل يعني قيداً لا يُسجَّل أبداً. */
class FinanceListenersRunInlineTest extends TestCase
{
    public function test_finance_listeners_are_not_queued(): void
    {
        foreach ([
            \App\Listeners\CreateCustodyEntry::class,
            \App\Listeners\Finance\CreateExpenseEntry::class,
            \App\Listeners\Finance\CreateInvoiceEntry::class,
            \App\Listeners\Finance\CreatePaymentEntry::class,
            \App\Listeners\Finance\CreatePayrollEntry::class,
            \App\Listeners\Finance\UpdateAccountBalances::class,
        ] as $listener) {
            $this->assertNotInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, (new \ReflectionClass($listener))->newInstanceWithoutConstructor());
        }
    }
}
