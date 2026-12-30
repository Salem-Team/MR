<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankInstrumentMovement extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'bank_instrument_id', 'type', 'amount', 'exchange_rate', 'due_date', 'posted_on', 'bank_account_id', 'account_id', 'notes', 'created_by'];

    protected $casts = ['amount' => 'float', 'exchange_rate' => 'float', 'due_date' => 'date:Y-m-d', 'posted_on' => 'date:Y-m-d'];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class)->withTrashed();
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(BankInstrument::class, 'bank_instrument_id');
    }
}
