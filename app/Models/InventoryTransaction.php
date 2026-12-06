<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'transaction_type',
        'quantity',
        'previous_stock',
        'new_stock',
        'reference_type',
        'reference_id',
        'assigned_to',
        'assigned_from',
        'notes',
        'user_id',
        'transaction_date',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'previous_stock' => 'integer',
        'new_stock' => 'integer',
        'assigned_to' => 'integer',
        'assigned_from' => 'integer',
        'transaction_date' => 'datetime',
    ];

    /**
     * Get the item that owns the transaction
     */
    public function item()
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /**
     * Get the user who made the transaction
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user the asset was assigned to
     */
    public function assignedToUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Get the user the asset was assigned from
     */
    public function assignedFromUser()
    {
        return $this->belongsTo(User::class, 'assigned_from');
    }

    /**
     * Scope for assignment transactions
     */
    public function scopeAssignments($query)
    {
        return $query->where('transaction_type', 'assignment');
    }

    /**
     * Scope for return transactions
     */
    public function scopeReturns($query)
    {
        return $query->where('transaction_type', 'return');
    }

    /**
     * Scope for transfer transactions
     */
    public function scopeTransfers($query)
    {
        return $query->where('transaction_type', 'transfer');
    }

    /**
     * Scope for maintenance transactions
     */
    public function scopeMaintenance($query)
    {
        return $query->where('transaction_type', 'maintenance');
    }

    /**
     * Get transaction type label
     */
    public function getTypeLabel()
    {
        return match ($this->transaction_type) {
            'assignment' => 'Assigned',
            'return' => 'Returned',
            'transfer' => 'Transferred',
            'maintenance' => 'Maintenance',
            'purchase' => 'Purchased',
            'retired' => 'Retired',
            default => 'Unknown'
        };
    }

    /**
     * Get transaction type color
     */
    public function getTypeColor()
    {
        return match ($this->transaction_type) {
            'assignment' => 'blue',
            'return' => 'green',
            'transfer' => 'purple',
            'maintenance' => 'yellow',
            'purchase' => 'indigo',
            'retired' => 'red',
            default => 'gray'
        };
    }
}
