<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'warehouse_id',
        'is_asset',
        'asset_group',
        'invoice_id',
        'name',
        'asset_tag',
        'serial_number',
        'description',
        'category',
        'quantity',
        'reserved_quantity',
        'unit',
        'brand',
        'model',
        'purchase_date',
        'purchase_price',
        'depreciation_rate',
        'warranty_until',
        'condition',
        'status',
        'assigned_to',
        'assigned_at',
        'location',
        'notes',
        'image',
    ];

    /** أنواع الأصول والأنواع الفرعية المقترحة (الفرعي هو عمود category). */
    public const ASSET_GROUPS = [
        'vehicles' => ['label' => 'سيارات', 'subtypes' => ['ملاكي', 'نقل', 'ربع نقل', 'ميكروباص', 'موتوسيكل']],
        'site_equipment' => ['label' => 'معدات موقع', 'subtypes' => ['خلاطة', 'مولد', 'ضاغط هوا', 'هزاز خرسانة']],
        'power_tools' => ['label' => 'عدد كهربائية', 'subtypes' => ['شنيور', 'هيلتي', 'صاروخ', 'منشار']],
        'painting' => ['label' => 'معدات دهان', 'subtypes' => ['ماكينة رش', 'صنفرة']],
        'wiring' => ['label' => 'معدات سلك وكهرباء', 'subtypes' => ['أجهزة قياس', 'سحب سلك', 'ماكينة لحام']],
        'office' => ['label' => 'أجهزة مكتب', 'subtypes' => ['لابتوب', 'شاشة', 'طابعة', 'موبايل']],
    ];

    public const DEFAULT_UNITS = ['قطعة', 'وحدة', 'سيارة', 'جهاز', 'طقم', 'متر', 'متر مربع', 'متر مكعب', 'كجم', 'طن', 'لتر', 'شيكارة', 'كرتونة'];

    public const DEFAULT_CATEGORIES = ['خامات بناء', 'كهرباء', 'سباكة', 'دهانات', 'سيراميك', 'عدد وأدوات', 'أثاث'];

    protected $casts = [
        'purchase_date' => 'date',
        'assigned_at' => 'datetime',
        'purchase_price' => 'decimal:2',
        'depreciation_rate' => 'decimal:2',
        'quantity' => 'integer',
    ];

    /** صنف حُذف أو تغير اسمه/وحدته لا يبقى حاملاً لحجز خامات العملاء. */
    protected static function booted(): void
    {
        $drop = function (self $item, string $name, ?string $unit) {
            if (($held = (int) $item->reserved_quantity) > 0) {
                $item->newQuery()->withTrashed()->whereKey($item->id)->update(['reserved_quantity' => 0]);
                $item->reserved_quantity = 0;
                app(\App\Services\Inventory\ReservationService::class)->rehome($item->warehouse_id, $name, $unit, $held);
            }
        };
        static::updated(function (self $item) use ($drop) {
            $norm = [\App\Services\InventoryStockAvailability::class, 'normalize'];
            if ($item->wasChanged(['name', 'unit'])
                && ($norm($item->name) !== $norm($item->getOriginal('name')) || $norm($item->unit) !== $norm($item->getOriginal('unit')))) {
                $drop($item, $item->getOriginal('name'), $item->getOriginal('unit'));
            }
        });
        static::deleted(fn (self $item) => $drop($item, $item->name, $item->unit));
        static::deleting(function (self $item) {
            if ((int) $item->quantity > 0 || $item->stockMovements()->withoutGlobalScopes()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'لا يمكن حذف الصنف «'.$item->name.'» لأن له رصيداً أو حركات مخزنية.']);
            }
        });
    }

    /**
     * Get transactions for this item
     */
    public function transactions()
    {
        return $this->hasMany(InventoryTransaction::class, 'item_id');
    }

    /**
     * Get assets created from this inventory item
     */
    public function assets()
    {
        return $this->hasMany(Asset::class);
    }

    /**
     * Get the user who has this asset assigned (for backward compatibility)
     */
    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Get the warehouse this item belongs to (optional)
     */
    /** نفس المنتج في كل المخازن: صف لكل مخزن بنفس الاسم والتصنيف والوحدة. */
    public function sameProduct(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('name', $this->name)->where('category', $this->category)->where('unit', $this->unit);
    }

    /** صفوف المنتج تشترك في ملف الصورة، فلا يُحذف ما يستخدمه صف آخر. */
    public function deleteImageIfUnshared(): void
    {
        if ($this->image && ! static::withTrashed()->where('image', $this->image)->whereKeyNot($this->id)->exists()) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($this->image);
        }
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Get the invoice that created this inventory item
     */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Get stock movements for this item
     */
    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class, 'item_id');
    }

    /**
     * Get damage records for this item
     */
    public function damageRecords()
    {
        return $this->hasMany(DamageRecord::class, 'item_id');
    }

    /** Low stock threshold from module settings; null = feature off. */
    public static function lowStockThreshold(): ?int
    {
        $t = \App\Models\ModuleSetting::get('inventory.low_stock_threshold');

        return $t === null || $t === '' ? null : (int) $t;
    }

    public function getIsLowStockAttribute(): bool
    {
        $t = static::lowStockThreshold();

        return $t !== null && $this->free_quantity <= $t;
    }

    public function scopeLowStock($query)
    {
        $t = static::lowStockThreshold();

        return $t === null ? $query->whereRaw('1 = 0') : $query->whereRaw(self::FREE_SQL.' <= ?', [$t]);
    }

    public const FREE_SQL = '(quantity - COALESCE(reserved_quantity, 0))';

    /** المتاح للاستخدام = الكمية - المحجوز لخامات العملاء. */
    public function getFreeQuantityAttribute(): int
    {
        return (int) $this->quantity - (int) $this->reserved_quantity;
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
     * Scope by category
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope by condition
     */
    public function scopeByCondition($query, $condition)
    {
        return $query->where('condition', $condition);
    }

    /**
     * Check if asset is assigned
     */
    public function isAssigned()
    {
        return $this->status === 'assigned' && $this->assigned_to !== null;
    }

    /**
     * Check if asset is available
     */
    public function isAvailable()
    {
        return $this->status === 'available';
    }

    /**
     * Get status badge color
     */
    public function getStatusColor()
    {
        return match ($this->status) {
            'available' => 'green',
            'assigned' => 'blue',
            'maintenance' => 'yellow',
            'retired' => 'red',
            default => 'gray'
        };
    }

    /**
     * Get condition badge color
     */
    public function getConditionColor()
    {
        return match ($this->condition) {
            'new' => 'green',
            'good' => 'blue',
            'fair' => 'yellow',
            'damaged' => 'orange',
            'retired' => 'red',
            default => 'gray'
        };
    }

    /**
     * Assign asset to user
     */
    public function assignTo($userId, $notes = null)
    {
        if ($this->isAssigned()) {
            throw new \Exception('Asset is already assigned to another user');
        }

        $previousUserId = $this->assigned_to;
        $this->assigned_to = $userId;
        $this->assigned_at = now();
        $this->status = 'assigned';
        $this->save();

        // Create transaction record
        $this->transactions()->create([
            'transaction_type' => 'assignment',
            'assigned_to' => $userId,
            'assigned_from' => $previousUserId,
            'notes' => $notes,
            'user_id' => auth()->id(),
            'transaction_date' => now(),
        ]);

        return $this;
    }

    /**
     * Unassign asset from user
     */
    public function unassign($notes = null)
    {
        $previousUserId = $this->assigned_to;

        $this->assigned_to = null;
        $this->assigned_at = null;
        $this->status = 'available';
        $this->save();

        // Create transaction record
        $this->transactions()->create([
            'transaction_type' => 'return',
            'assigned_to' => null,
            'assigned_from' => $previousUserId,
            'notes' => $notes,
            'user_id' => auth()->id(),
            'transaction_date' => now(),
        ]);

        return $this;
    }

    /**
     * Transfer asset to another user
     */
    public function transferTo($newUserId, $notes = null)
    {
        $previousUserId = $this->assigned_to;

        $this->assigned_to = $newUserId;
        $this->assigned_at = now();
        $this->status = 'assigned';
        $this->save();

        // Create transaction record
        $this->transactions()->create([
            'transaction_type' => 'transfer',
            'assigned_to' => $newUserId,
            'assigned_from' => $previousUserId,
            'notes' => $notes,
            'user_id' => auth()->id(),
            'transaction_date' => now(),
        ]);

        return $this;
    }
}
