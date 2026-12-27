<?php

use App\Models\Finance\BankAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/** رصيد البنك المربوط بالدليل = رصيد حسابه من القيود (آمنة للتكرار). القيمة القديمة تُسجَّل في اللوج. */
return new class extends Migration
{
    public function up(): void
    {
        BankAccount::whereNotNull('account_id')->get()->each(function (BankAccount $bank) {
            $old = $bank->balance;
            $bank->save();
            if ($bank->wasChanged('balance')) {
                Log::info('Bank balance synced from ledger', ['bank_account_id' => $bank->id, 'old' => $old, 'new' => $bank->balance]);
            }
        });
    }

    public function down(): void {}
};
