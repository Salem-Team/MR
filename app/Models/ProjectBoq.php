<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخة مجمدة من مقايسة العميل لمشروع؛ كل تجميد صف جديد والأحدث هو المعروض. */
class ProjectBoq extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'project_id', 'number', 'issued_at', 'admin_pct', 'vat_pct', 'discount', 'total', 'items', 'estimated_cost', 'frozen_by', 'frozen_at'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'items' => 'array',
            'total' => 'float',
            'estimated_cost' => 'float',
            'frozen_at' => 'datetime',
        ];
    }

    public function frozenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'frozen_by');
    }
}
