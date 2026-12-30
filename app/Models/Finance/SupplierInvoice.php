<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** فاتورة مورد: ذمة دائنة بتاريخ استحقاق. المرتبطة بأمر توريد مستلَم يُرحَّل منها الفرق فقط. */
class SupplierInvoice extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['tenant_id', 'supplier_id', 'invoice_number', 'invoice_date', 'due_date', 'supply_order_id', 'project_id', 'cost_center_id', 'account_id', 'subtotal', 'tax_amount', 'notes', 'created_by'];

    protected $casts = ['invoice_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'subtotal' => 'float', 'tax_amount' => 'float'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }
}
