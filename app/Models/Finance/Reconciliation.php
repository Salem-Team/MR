<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Reconciliation extends Model
{
    use HasFactory;

    protected $fillable = [
        'reconciliation_type',
        'reconciliation_date',
        'entity_type',
        'entity_id',
        'account_id',
        'system_balance',
        'actual_balance',
        'difference',
        'status',
        'reconciled_by',
        'reconciled_at',
        'notes',
    ];

    protected $casts = [
        'reconciliation_date' => 'date:Y-m-d',
        'reconciled_at' => 'datetime',
        'system_balance' => 'decimal:2',
        'actual_balance' => 'decimal:2',
        'difference' => 'decimal:2',
    ];

    /**
     * Get the entity (polymorphic)
     */
    public function entity(): MorphTo
    {
        return $this->morphTo('entity');
    }

    /**
     * Get the account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    /**
     * Get the user who reconciled
     */
    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'reconciled_by');
    }

    /**
     * Calculate difference
     */
    public function calculateDifference(): void
    {
        $this->difference = $this->actual_balance - $this->system_balance;
        $this->save();
    }

    /**
     * Mark as reconciled
     */
    public function markAsReconciled(\App\Models\User $user): void
    {
        $this->update([
            'status' => 'Reconciled',
            'reconciled_by' => $user->id,
            'reconciled_at' => now(),
        ]);
    }

    /**
     * Check if difference needs adjustment
     */
    public function needsAdjustment(): bool
    {
        return abs($this->difference) > 0.01;
    }

    /**
     * Scope for pending reconciliations
     */
    public function scopePending($query)
    {
        return $query->where('status', 'Pending');
    }

    /**
     * Scope for reconciled
     */
    public function scopeReconciled($query)
    {
        return $query->where('status', 'Reconciled');
    }
}
