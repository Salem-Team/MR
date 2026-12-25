<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;

/** مرفق سند (فاتورة، إيصال تحويل): على القرص الخاص ولا يُفتح إلا عبر السند. */
class VoucherAttachment extends Model
{
    protected $fillable = ['voucher_id', 'original_filename', 'file_path', 'file_size', 'uploaded_by'];
}
