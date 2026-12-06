<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustodyRenewal extends Model
{
    protected $fillable = [
        'custody_id',
        'renewed_at',
        'amount_added',
        'renewed_by',
        'notes',
    ];

    protected $casts = [
        'renewed_at' => 'datetime',
        'amount_added' => 'decimal:2',
    ];

    public function custody(): BelongsTo
    {
        return $this->belongsTo(Custody::class);
    }

    public function renewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'renewed_by');
    }
}
