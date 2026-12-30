<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صف مرحلة في رحلة العميل؛ الصف المفتوح (completed_at فارغ) هو المرحلة الحالية. */
class ClientAssignment extends Model
{
    use BelongsToTenant;

    public const STAGES = ['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials', 'boq_pricing', 'offer'];

    protected $fillable = ['tenant_id', 'client_id', 'stage', 'user_id', 'assigned_at', 'completed_at', 'meta'];

    protected $casts = ['assigned_at' => 'datetime', 'completed_at' => 'datetime', 'meta' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** للمراحل المفتوحة فقط: مسؤولها، أو مساعد العميل بصلاحية workflow.helpers.act (العرض مالي فيُحجب عمّن لا يرى الأرقام). */
    public function scopeHeldBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $w) => $w->where('client_assignments.user_id', $user->id)
            ->when($user->hasPermission('workflow.helpers.act'), fn (Builder $w) => $w->orWhere(fn (Builder $h) => $h
                ->whereHas('client.helpers', fn (Builder $u) => $u->whereKey($user->id))
                ->when(! $user->seesOffer(), fn (Builder $h) => $h->whereNotIn('client_assignments.stage', \App\Services\ClientWorkflowService::HIDDEN_FROM_BLIND)))));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
