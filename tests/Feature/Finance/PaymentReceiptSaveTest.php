<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\Payment;
use Illuminate\Support\Facades\Schema;

class PaymentReceiptSaveTest extends FinanceAuditTestCase
{
    public function test_client_receipt_with_transaction_id_saves(): void
    {
        $this->post(route('finance.payments.store'), [
            'client_name' => 'عميل', 'amount' => 100, 'currency' => 'EGP', 'payment_method' => 'cash',
            'payment_date' => now()->toDateString(), 'status' => 'completed', 'transaction_id' => 'TX-1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('TX-1', Payment::query()->firstOrFail()->transaction_id);
        $missing = array_diff((new Payment)->getFillable(), Schema::getColumnListing('payments'));
        $this->assertSame([], array_values($missing));
    }
}
