<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardEventFeed extends Model
{
    public $timestamps = false;

    protected $table = 'dashboard_event_feed';

    protected static function booted(): void
    {
        static::creating(function (DashboardEventFeed $row) {
            if ($row->created_at === null) {
                $row->created_at = now();
            }
        });
    }

    protected $fillable = [
        'tenant_id',
        'type',
        'entity_id',
        'client_id',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
