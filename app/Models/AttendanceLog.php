<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'date',
        'check_in_at',
        'check_out_at',
        'check_in_lat',
        'check_in_lng',
        'check_in_accuracy',
        'check_out_lat',
        'check_out_lng',
        'check_out_accuracy',
        'work_from',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'check_in_lat' => 'decimal:8',
        'check_in_lng' => 'decimal:8',
        'check_out_lat' => 'decimal:8',
        'check_out_lng' => 'decimal:8',
        'check_in_accuracy' => 'integer',
        'check_out_accuracy' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Duration of this session in minutes (0 if not checked out yet) */
    public function getDurationMinutesAttribute(): int
    {
        if (! $this->check_out_at) {
            return 0;
        }

        return (int) $this->check_in_at->diffInMinutes($this->check_out_at);
    }
}
