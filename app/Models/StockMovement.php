<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToTenant, HasFactory;

    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_DAMAGE = 'damage';

    protected $fillable = [
        'tenant_id',
        'cost_center',
        'number',
        'client_id',
        'project_id',
        'warehouse_id',
        'item_id',
        'type',
        'quantity',
        'previous_quantity',
        'new_quantity',
        'from_warehouse_id',
        'to_warehouse_id',
        'reference_type',
        'reference_id',
        'user_id',
        'notes',
        'movement_date',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'previous_quantity' => 'integer',
        'new_quantity' => 'integer',
        'movement_date' => 'datetime',
    ];

    protected static function booted(): void
    {
        // رقم الحركة يُعيَّن هنا فقط ليغطي كل مسارات الإنشاء. shortcut: MAX+1 بلا قفل صف؛ داخل معاملة قاعدة بيانات تعمل بالتسلسل كفاية، والفهرس الفريد يمنع التكرار، رقّه لعدّاد مخصص عند تزامن عالٍ.
        static::creating(function (self $m) {
            if ($m->number) {
                return;
            }
            $year = ($m->movement_date ?? now())->format('Y');
            $prefix = "MV-{$year}-";
            $last = static::withoutGlobalScopes()->where('tenant_id', $m->tenant_id)
                ->where('number', 'like', $prefix.'%')
                ->orderByRaw('length(number) desc')->orderByDesc('number')->value('number');
            $m->number = $prefix.str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed(); // history keeps the name of a deleted warehouse
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_IN => 'إدخال',
            self::TYPE_OUT => 'إخراج',
            self::TYPE_TRANSFER => 'تحويل',
            self::TYPE_ADJUSTMENT => 'تسوية',
            self::TYPE_DAMAGE => 'تالف',
        ];
    }
}
