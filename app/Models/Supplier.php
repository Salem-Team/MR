<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['tenant_id', 'name', 'phone', 'email', 'contact_person', 'category', 'address', 'notes', 'status', 'kind', 'tax_number', 'commercial_register'];

    public const KINDS = ['supplier' => 'مورد', 'subcontractor' => 'مقاول باطن'];

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class);
    }
}
