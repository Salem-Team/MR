<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'inventory_item_id',
        'asset_tag',
        'serial_number',
        'condition',
        'status',
        'assigned_to',
        'assigned_at',
        'location',
        'place',
        'notes',
        'purchase_price',
        'scrap_value',
        'depreciation_method',
        'useful_life_months',
        'depreciation_start_date',
    ];

    /** الجهة الموجود بها الأصل. */
    public const PLACES = [
        'technical_office' => 'المكتب الفني',
        'site' => 'الموقع',
        'hr' => 'الموارد البشرية',
        'management' => 'الإدارة',
        'purchasing' => 'المشتريات',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'purchase_price' => 'decimal:2',
        'scrap_value' => 'decimal:2',
        'depreciation_start_date' => 'date:Y-m-d',
    ];

    public function additions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetAddition::class);
    }

    public function depreciations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    /**
     * Get the inventory item this asset belongs to
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    /**
     * Get the user this asset is assigned to
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Scope for available assets
     */
    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }

    /**
     * Scope for assigned assets
     */
    public function scopeAssigned($query)
    {
        return $query->where('status', 'assigned');
    }

    /**
     * Scope for assets in maintenance
     */
    public function scopeMaintenance($query)
    {
        return $query->where('status', 'maintenance');
    }

    /**
     * Scope for retired assets
     */
    public function scopeRetired($query)
    {
        return $query->where('status', 'retired');
    }

    /**
     * Scope for out of order assets
     */
    public function scopeOutOfOrder($query)
    {
        return $query->where('status', 'out_of_order');
    }

    /**
     * Scope for broken assets
     */
    public function scopeBroken($query)
    {
        return $query->where('status', 'broken');
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'available' => 'متاح',
            'assigned' => 'معين',
            'maintenance' => 'في الصيانة',
            'out_of_order' => 'متعطل',
            'broken' => 'تالف',
            'retired' => 'متقاعد',
            default => $this->status,
        };
    }

    /**
     * Get condition label in Arabic
     */
    public function getConditionLabelAttribute(): string
    {
        return match ($this->condition) {
            'new' => 'جديد',
            'good' => 'جيد',
            'fair' => 'متوسط',
            'damaged' => 'تالف',
            'retired' => 'متقاعد',
            default => $this->condition,
        };
    }

    /**
     * Assign asset to user
     */
    public function assignTo($userId, $notes = null)
    {
        if ($this->status === 'assigned' && $this->assigned_to) {
            throw new \Exception('الأصل معين بالفعل لمستخدم آخر');
        }

        $this->assigned_to = $userId;
        $this->assigned_at = now();
        $this->status = 'assigned';
        $this->save();
        $this->logCustody('assigned', $userId, $notes);

        return $this;
    }

    /**
     * Unassign asset from user
     */
    public function unassign($notes = null)
    {
        $previous = $this->assigned_to;
        $this->assigned_to = null;
        $this->assigned_at = null;
        $this->status = 'available';
        $this->save();
        $this->logCustody('returned', $previous, $notes);

        return $this;
    }

    /**
     * Transfer asset to another user
     */
    public function transferTo($newUserId, $notes = null)
    {
        $this->assigned_to = $newUserId;
        $this->assigned_at = now();
        $this->status = 'assigned';
        $this->save();
        $this->logCustody('transferred', $newUserId, $notes);

        return $this;
    }

    public function custodyLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetCustodyLog::class)->latest('id');
    }

    private function logCustody(string $action, $userId, $notes): void
    {
        $this->custodyLogs()->create(['action' => $action, 'user_id' => $userId, 'performed_by' => auth()->id(), 'notes' => $notes]);
    }
}
