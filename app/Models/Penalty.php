<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** عقوبة في سجل الموظف. خصمها طلب خصم عادي يمر بنفس اعتماد «الإضافات والخصومات». */
class Penalty extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['tenant_id', 'user_id', 'penalty_type_id', 'penalty_date', 'reason', 'salary_adjustment_request_id', 'created_by'];

    protected $casts = ['penalty_date' => 'date:Y-m-d'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PenaltyType::class, 'penalty_type_id');
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(SalaryAdjustmentRequest::class, 'salary_adjustment_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** المبلغ لا يراه إلا صاحبه ومديره ومن يرى راتبه (كصفحة الإضافات والخصومات). */
    public function toRow(User $viewer): array
    {
        $seesAmount = $this->user && ($viewer->canSeeSalaryOf($this->user) || (int) $this->user->manager_id === (int) $viewer->id);

        return [
            'id' => $this->id,
            'user' => $this->user?->only(['id', 'name', 'email', 'phone', 'employee_code']),
            'type' => $this->type?->name,
            'date' => $this->penalty_date?->toDateString(),
            'reason' => $this->reason,
            'created_by' => $this->creator?->name,
            'deduction' => $seesAmount && $this->adjustment ? (float) $this->adjustment->amount : null,
            'deduction_status' => $this->adjustment?->status,
            'deduction_month' => $this->adjustment ? "{$this->adjustment->month}/{$this->adjustment->year}" : null,
        ];
    }
}
