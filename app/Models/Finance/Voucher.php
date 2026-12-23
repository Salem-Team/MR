<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** سند قبض/صرف: رقم ورقم دفتر فوق حركة مالية قائمة. لا يُحذف أبداً فلا يُعاد رقمه. */
class Voucher extends Model
{
    use BelongsToTenant;

    public const TYPES = ['receipt' => 'سند قبض', 'payment' => 'سند صرف'];

    protected $fillable = ['tenant_id', 'type', 'number', 'book_number', 'source_type', 'source_id'];

    public function getCodeAttribute(): string
    {
        return ($this->type === 'receipt' ? 'RV-' : 'PV-').str_pad((string) $this->number, 5, '0', STR_PAD_LEFT);
    }
}
