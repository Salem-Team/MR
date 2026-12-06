<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutonomousSystemInsight extends Model
{
    protected $table = 'autonomous_system_insights';

    protected $fillable = ['type', 'module', 'title', 'summary', 'data', 'priority', 'generated_at'];

    protected $casts = [
        'data' => 'array',
        'generated_at' => 'datetime',
    ];
}
