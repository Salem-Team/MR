<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiabilityPayment extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'liability_id', 'amount', 'payment_date', 'payment_method', 'bank_account_id', 'created_by'];

    protected $casts = ['amount' => 'float', 'payment_date' => 'date:Y-m-d'];

    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
