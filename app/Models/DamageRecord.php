<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DamageRecord extends Model
{
    use BelongsToTenant, HasFactory;

    public const REASON_DAMAGE = 'damage';

    public const REASON_EXPIRED = 'expired';

    public const REASON_LOST = 'lost';

    public const REASON_OTHER = 'other';

    protected $fillable = [
        'tenant_id',
        'item_id',
        'warehouse_id',
        'project_id',
        'quantity',
        'reason',
        'notes',
        'requires_approval',
        'approved_at',
        'approved_by',
        'user_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'requires_approval' => 'boolean',
        'approved_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public static function reasonLabels(): array
    {
        return [
            self::REASON_DAMAGE => 'تالف',
            self::REASON_EXPIRED => 'منتهي الصلاحية',
            self::REASON_LOST => 'مفقود',
            self::REASON_OTHER => 'أخرى',
        ];
    }
}
