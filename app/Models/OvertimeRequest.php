<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TwoStageApproval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب واحد لكل موظف في الشهر، يُجمع من الحضور. */
class OvertimeRequest extends Model
{
    use BelongsToTenant, TwoStageApproval;

    protected $fillable = [
        'tenant_id', 'user_id', 'month', 'year', 'minutes', 'hour_rate', 'amount',
        'status', 'approved_by', 'approved_at', 'rejection_reason',
    ];

    protected $casts = [
        'month' => 'integer',
        'year' => 'integer',
        'minutes' => 'integer',
        'hour_rate' => 'decimal:2',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
