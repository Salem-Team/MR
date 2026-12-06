<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'purchase_date',
        'purchase_price',
        'current_value',
        'depreciation_rate',
        'status', // e.g., 'active', 'disposed', 'under_maintenance'
        'location',
        'assigned_to_user_id',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'purchase_price' => 'decimal:2',
        'current_value' => 'decimal:2',
        'depreciation_rate' => 'decimal:2',
    ];

    public function assignedToUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to_user_id');
    }
}
