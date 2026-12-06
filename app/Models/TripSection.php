<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TripSection extends Model
{
    use HasFactory;

    protected $fillable = [
        'trip_id',
        'name',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    /**
     * Get the trip this section belongs to
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * Get all fields for this section
     */
    public function fields(): HasMany
    {
        return $this->hasMany(TripSectionField::class)->orderBy('order');
    }
}
