<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Finance\Expense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingNomination extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'training_course_id', 'user_id', 'nominated_by', 'status',
        'decided_by', 'decided_at', 'rejection_reason', 'expense_id',
    ];

    protected $casts = ['decided_at' => 'datetime'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class, 'training_course_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function nominator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'nominated_by')->withTrashed();
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
