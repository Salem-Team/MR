<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSecurityProfile extends Model
{
    protected $fillable = [
        'user_id',
        'last_login_ip',
        'last_login_country',
        'last_user_agent_hash',
        'last_lat',
        'last_lng',
        'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'last_lat' => 'float',
            'last_lng' => 'float',
            'last_login_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
