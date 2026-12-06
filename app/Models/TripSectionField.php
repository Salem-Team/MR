<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripSectionField extends Model
{
    use HasFactory;

    protected $fillable = [
        'trip_section_id',
        'key',
        'value',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    /**
     * Get the section this field belongs to
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(TripSection::class);
    }
}
