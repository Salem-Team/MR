<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoadmapMilestone extends Model
{
    protected $fillable = [
        'roadmap_id',
        'name',
        'description',
        'target_date',
        'progress',
        'status',
        'order',
    ];

    protected $casts = [
        'target_date' => 'date',
        'progress' => 'integer',
        'order' => 'integer',
    ];

    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'in_progress' => 'قيد التنفيذ',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }
}
