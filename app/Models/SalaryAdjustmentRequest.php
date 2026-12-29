<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TwoStageApproval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryAdjustmentRequest extends Model
{
    use BelongsToTenant, TwoStageApproval;

    public const TYPES = ['addition' => 'إضافة', 'deduction' => 'خصم'];

    protected $fillable = [
        'tenant_id', 'user_id', 'created_by', 'type', 'amount', 'month', 'year', 'reason',
        'status', 'approved_by', 'approved_at', 'rejection_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'month' => 'integer',
        'year' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
