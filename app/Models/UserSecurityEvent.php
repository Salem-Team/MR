<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSecurityEvent extends Model
{
    public const TYPE_LOGIN = 'login';

    public const TYPE_LOGOUT = 'logout';

    public const TYPE_PASSWORD_CHANGED = 'password_changed';

    public const TYPE_PASSWORD_RESET = 'password_reset';

    public const TYPE_LOGIN_FAILED = 'login_failed';

    protected $fillable = [
        'user_id',
        'session_id',
        'event_type',
        'ip_address',
        'user_agent',
        'device_label',
        'location_summary',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
