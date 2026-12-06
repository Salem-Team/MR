<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettlementEntry extends Model
{
    protected $fillable = [
        'client_file_id',
        'entry_date',
        'description',
        'fees',
        'charges',
        'payment',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'fees' => 'decimal:2',
        'charges' => 'decimal:2',
        'payment' => 'decimal:2',
    ];

    public function clientFile(): BelongsTo
    {
        return $this->belongsTo(ClientFile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * صافي الحركة: أتعاب + رسوم - الدفعة
     */
    public function getNetAmountAttribute(): float
    {
        return (float) $this->fees + (float) $this->charges - (float) $this->payment;
    }
}
