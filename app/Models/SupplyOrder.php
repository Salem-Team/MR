<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplyOrder extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'project_id', 'client_id', 'supplier_id', 'notes', 'number', 'status', 'requested_by', 'requested_at', 'received_at'];

    /** أسعار الوحدات من نموذج الاستلام [material_id => price]؛ لا تُحفظ على الأمر. */
    public array $unitCosts = [];

    protected $casts = ['requested_at' => 'datetime', 'received_at' => 'datetime'];

    /** كل مسار يغيّر الحالة يمر من هنا فلا يمكن تخطي إدخال المخزون أو تحرير الحجز. */
    protected static function booted(): void
    {
        static::updated(function (self $o) {
            if (! $o->wasChanged('status')) {
                return;
            }
            if ($o->status === 'received') {
                app(\App\Services\Inventory\SupplyOrderReceiving::class)->receive($o);
            } elseif ($o->status === 'cancelled') {
                // ما حُرر من المخزون لا يظل معروضاً كمتاح للخامة (وإلا طالب به سطران).
                $o->materials->where('reserved_qty', '>', 0)->each(function (ClientMaterial $m) {
                    $r = app(\App\Services\Inventory\ReservationService::class);
                    $r->releaseMaterial($m);
                    $r->hold($m, 0);
                });
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ClientMaterial::class);
    }
}
