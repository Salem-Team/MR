<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientMaterialReturn extends Model
{
    use BelongsToTenant;

    public const TYPES = ['returned' => 'رجعت للمخزن', 'external' => 'شراء من الخارج'];

    protected $fillable = ['tenant_id', 'project_id', 'client_id', 'client_material_id', 'name', 'unit', 'type', 'quantity', 'warehouse_id', 'user_id', 'note', 'request_qty', 'available_cut', 'unlinked_supply_order_id'];

    protected $casts = ['quantity' => 'integer', 'request_qty' => 'integer', 'available_cut' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
