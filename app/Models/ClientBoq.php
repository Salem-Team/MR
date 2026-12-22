<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientBoq extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'client_id', 'number', 'issued_at', 'status', 'admin_pct', 'vat_pct', 'discount', 'supervision_pct', 'notes'];

    protected function casts(): array
    {
        return ['issued_at' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClientBoqItem::class)->orderBy('group_no')->orderBy('sort');
    }

    /** @return array{subtotal: float, admin: float, vat: float, discount: float, total: float, groups: array} */
    public function totals(): array
    {
        $groups = [];
        foreach ($this->items as $i) {
            $g = &$groups[$i->group_no];
            $g ??= ['group_no' => (int) $i->group_no, 'group_name' => $i->group_name, 'total' => 0.0];
            $g['total'] += (float) $i->qty * (float) $i->unit_price;
            unset($g);
        }
        $subtotal = round(array_sum(array_column($groups, 'total')), 2);
        $admin = round($subtotal * (float) $this->admin_pct / 100, 2);
        $vat = round(($subtotal + $admin) * (float) $this->vat_pct / 100, 2);
        $discount = round((float) $this->discount, 2);

        return [
            'subtotal' => $subtotal,
            'admin' => $admin,
            'vat' => $vat,
            'discount' => $discount,
            'total' => round($subtotal + $admin + $vat - $discount, 2),
            'groups' => array_values(array_map(fn ($g) => [
                'group_no' => $g['group_no'],
                'group_name' => $g['group_name'],
                'total' => round($g['total'], 2),
                'pct' => $subtotal > 0 ? round($g['total'] / $subtotal * 100, 1) : 0,
            ], $groups)),
        ];
    }
}
