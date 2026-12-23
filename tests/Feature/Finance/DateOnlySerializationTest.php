<?php

namespace Tests\Feature\Finance;

use App\Models\ClientFileInvoicePayment;
use App\Models\CustodyExpense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Reconciliation;
use App\Models\SupplierPayment;
use Tests\TestCase;

class DateOnlySerializationTest extends TestCase
{
    public function test_date_only_columns_do_not_shift_a_day_east_of_utc(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Africa/Cairo');
        try {
            foreach ([[JournalEntry::class, 'entry_date'], [Reconciliation::class, 'reconciliation_date'], [CustodyExpense::class, 'expense_date'], [SupplierPayment::class, 'payment_date'], [ClientFileInvoicePayment::class, 'payment_date']] as [$model, $column]) {
                $this->assertSame('2026-03-01', (new $model([$column => '2026-03-01']))->toArray()[$column]);
            }
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function test_payload_datetimes_are_shown_in_the_app_timezone(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Africa/Cairo');
        try {
            $this->assertSame('2026/12/23 04:27 م', system_format_payload_dates('2026-12-23T14:27:25.000000Z'));
            $this->assertSame('2026/12/24 12:30 ص', system_format_payload_dates('2026-12-23T22:30:00.000000Z'));
            $this->assertSame('2026/12/23 04:27 م', system_format_payload_dates('2026-12-23 16:27:25'));
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
