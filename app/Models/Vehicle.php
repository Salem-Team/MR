<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'plate_number',
        'type',
        'brand',
        'model',
        'year',
        'color',
        'source_type',
        'asset_id',
        'rental_company',
        'rental_contact',
        'rental_cost',
        'status',
        'notes',
    ];

    protected $casts = [
        'year' => 'integer',
        'rental_cost' => 'decimal:2',
    ];

    /**
     * Get the asset (if linked)
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Get all trips for this vehicle
     */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'available' => 'متاحة',
            'in_use' => 'قيد الاستخدام',
            'maintenance' => 'في الصيانة',
            'out_of_service' => 'خارج الخدمة',
            default => 'غير محدد',
        };
    }

    /**
     * Get source type label in Arabic
     */
    public function getSourceTypeLabelAttribute(): string
    {
        return match ($this->source_type) {
            'asset' => 'من الأصول',
            'rented' => 'متأجرة',
            default => 'غير محدد',
        };
    }
}
