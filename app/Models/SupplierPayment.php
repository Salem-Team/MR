<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Cheque;
use App\Services\Finance\InventoryPostingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** دفعة لمورد: تُرحَّل Dr الموردين / Cr النقدية أو البنك، وتعديلها أو حذفها يعكس قيدها. */
class SupplierPayment extends Model
{
    use BelongsToTenant;

    public const METHODS = ['cash' => 'نقداً', 'bank_transfer' => 'تحويل بنكي', 'instapay' => 'إنستاباي', 'cheque' => 'شيك'];

    protected $fillable = ['tenant_id', 'supplier_id', 'amount', 'payment_date', 'payment_method', 'bank_account_id', 'notes', 'created_by', 'is_advance', 'project_id', 'cost_center_id'];

    protected $casts = ['amount' => 'decimal:2', 'payment_date' => 'date:Y-m-d', 'is_advance' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn (self $p) => app(InventoryPostingService::class)->syncSupplierPayment($p));
        static::deleted(function (self $p) {
            app(InventoryPostingService::class)->syncSupplierPayment($p, true);
            Cheque::where('supplier_payment_id', $p->id)->update(['status' => 'issued', 'supplier_payment_id' => null, 'settled_at' => null]);
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(Finance\CostCenter::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
