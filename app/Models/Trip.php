<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trip extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_method',
        'bank_account_id',
        'project_id',
        'vehicle_id',
        'trip_name',
        'description',
        'trip_date',
        'start_time',
        'end_time',
        'duration_minutes',
        'origin',
        'destination',
        'distance_km',
        'cost',
        'driver_type',
        'driver_id',
        'external_driver_name',
        'external_driver_phone',
        'external_driver_id_number',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'trip_date' => 'date',
        'start_time' => 'string',
        'end_time' => 'string',
        'duration_minutes' => 'integer',
        'distance_km' => 'decimal:2',
        'cost' => 'decimal:2',
    ];

    /**
     * Get the vehicle for this trip
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * Get the driver (if employee)
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * Get the user who created this trip
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get all sections for this trip
     */
    public function sections(): HasMany
    {
        return $this->hasMany(TripSection::class)->orderBy('order');
    }

    /**
     * Calculate duration from start and end time
     */
    public function calculateDuration(): ?int
    {
        if ($this->start_time && $this->end_time) {
            $start = $this->start_time instanceof \Carbon\Carbon ? $this->start_time : \Carbon\Carbon::parse($this->start_time);
            $end = $this->end_time instanceof \Carbon\Carbon ? $this->end_time : \Carbon\Carbon::parse($this->end_time);

            return $start->diffInMinutes($end);
        }

        return null;
    }

    /**
     * Boot method to auto-calculate duration
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($trip) {
            if ($trip->start_time && $trip->end_time && ! $trip->duration_minutes) {
                $trip->duration_minutes = $trip->calculateDuration();
            }
        });
    }
}
