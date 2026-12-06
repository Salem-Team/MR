<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForgotPasswordRequest extends Model
{
    protected $fillable = [
        'email',
        'full_name',
        'phone',
        'preferred_contact_method',
        'notes',
        'status',
        'ip_address',
        'user_agent',
        'reviewed_at',
        'reviewed_by',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];
}
