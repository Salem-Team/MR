<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إيداع أو سحب أو تحويل بين الخزائن والبنوك. الطرف الفارغ = النقدية الرئيسية. */
class CashTransfer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'from_bank_account_id', 'to_bank_account_id', 'amount', 'transfer_date', 'reference', 'project_id', 'cost_center_id', 'notes', 'created_by'];

    protected $casts = ['amount' => 'float', 'transfer_date' => 'date:Y-m-d'];

    public function from(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'from_bank_account_id')->withTrashed();
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'to_bank_account_id')->withTrashed();
    }

    public function getTypeLabelAttribute(): string
    {
        $bank = fn (?BankAccount $a) => $a && $a->kind !== 'cash';

        return match (true) {
            $bank($this->to) && ! $bank($this->from) => 'إيداع',
            $bank($this->from) && ! $bank($this->to) => 'سحب',
            default => 'تحويل',
        };
    }
}
