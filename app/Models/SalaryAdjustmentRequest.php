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
        'status', 'approved_by', 'approved_at', 'rejection_reason', 'group_id', 'original_month', 'original_year',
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

    /** أقساط الخصم المقسم تُعتمد وتُرفض معاً؛ الطلب المفرد مجموعة من صف واحد. */
    public function group(): \Illuminate\Database\Eloquent\Builder
    {
        return $this->group_id ? self::where('group_id', $this->group_id) : self::whereKey($this->id);
    }
}
