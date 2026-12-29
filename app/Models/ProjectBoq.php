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

    /** نسخة من مقايسة عميل المشروع بأسعارها؛ null لو بلا بنود. */
    public static function freezeFor(Project $project, ?int $userId): ?self
    {
        $boq = $project->client?->boq()->with('items')->first();
        if (! $boq || $boq->items->isEmpty()) {
            return null;
        }

        return $project->boqs()->create([
            'tenant_id' => $project->tenant_id,
            'number' => $boq->number,
            'issued_at' => $boq->issued_at,
            'admin_pct' => $boq->admin_pct,
            'vat_pct' => $boq->vat_pct,
            'discount' => $boq->discount,
            'total' => $boq->totals()['total'],
            'items' => $boq->items->map->only(['group_no', 'group_name', 'code', 'sub_statement', 'description', 'unit', 'qty', 'unit_price', 'notes', 'extra'])->all(),
            // التكلفة التقديرية للمشروع: تنتقل للنسخة الجديدة
            'estimated_cost' => $project->boqs()->latest('id')->first()?->estimated_cost,
            'frozen_by' => $userId,
            'frozen_at' => now(),
        ]);
    }

    public function frozenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'frozen_by');
    }
}
