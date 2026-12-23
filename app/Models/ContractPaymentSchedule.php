<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContractPaymentSchedule extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STATUSES = ['pending', 'due', 'paid', 'cancelled'];

    protected $fillable = [
        'tenant_id',
        'contract_id',
        'title',
        'percentage',
        'amount',
        'due_date',
        'milestone',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'percentage' => 'decimal:4',
        'amount' => 'decimal:2',
        'due_date' => 'date:Y-m-d',
        'sort_order' => 'integer',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'due' => 'مستحق',
            'paid' => 'مدفوع',
            'cancelled' => 'ملغي',
            default => (string) $this->status,
        };
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
