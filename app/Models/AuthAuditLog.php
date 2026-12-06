<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'personal_access_token_id',
        'api_refresh_token_id',
        'action',
        'ip_address',
        'user_agent_hash',
        'user_agent_excerpt',
        'metadata',
        'risk_level',
        'risk_score',
        'risk_signals',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'risk_signals' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
