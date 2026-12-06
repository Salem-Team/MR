<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErpBrainAlert extends Model
{
    protected $table = 'erp_brain_alerts';

    protected $fillable = [
        'severity',
        'category',
        'title',
        'message',
        'source',
        'context',
        'action_url',
        'resolved',
        'resolved_at',
        'resolved_by',
    ];

    protected $casts = [
        'context' => 'array',
        'resolved' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public static function severityLevels(): array
    {
        return ['info', 'warning', 'error', 'critical'];
    }

    public static function categories(): array
    {
        return [
            'system',
            'financial',
            'performance',
            'security',
            'data_integrity',
            'module',
            'ui',
        ];
    }
}
