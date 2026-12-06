<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutonomousSystemMetric extends Model
{
    protected $table = 'autonomous_system_metrics';

    protected $fillable = ['category', 'name', 'value', 'meta', 'measured_at'];

    protected $casts = [
        'value' => 'decimal:4',
        'meta' => 'array',
        'measured_at' => 'datetime',
    ];
}
