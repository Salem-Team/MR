<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Finance\CostCenter;
use Illuminate\Database\Eloquent\Builder;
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
        'cost_center_id',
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
        // الحركة المربوطة بمشروع تحمل مركز تكلفته؛ هنا ليغطي كل المسارات. التحديث الجماعي (query update) لا يمر من هنا
        static::saving(function (self $m) {
            if ($m->project_id && $m->isDirty('project_id')) {
                $m->cost_center_id = CostCenter::idForProject($m->project_id) ?? $m->cost_center_id;
            }
        });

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

    /** الصرف على هذه المشاريع ومرتجعاتها. */
    public function scopeIssuedToProjects(Builder $query, iterable $projectIds): void
    {
        $query->whereIn('project_id', $projectIds)
            ->where(fn ($t) => $t->where('type', self::TYPE_OUT)->orWhere('reference_type', ClientMaterialReturn::class));
    }

    /** وارد المخازن: إدخال أو تحويل داخل؛ دون مرتجعات العملاء وعكس الحركات. */
    public function scopeIncomingTo(Builder $query, iterable $warehouseIds): Builder
    {
        return $query->whereIn('warehouse_id', $warehouseIds)
            ->where(fn ($q) => $q->where('type', self::TYPE_IN)->orWhere(fn ($w) => $w->where('type', self::TYPE_TRANSFER)->where('quantity', '>', 0)))
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhereNotIn('reference_type', [ClientMaterialReturn::class, 'stock_movement']));
    }

    /** يستبعد الحركات المعكوسة. */
    public function scopeNotReversed(Builder $query): void
    {
        $query->whereNotIn('id', self::query()->where('reference_type', 'stock_movement')->select('reference_id'));
    }

    /** صف خامة (صرف/مرتجع/وارد) بلا أسعار. */
    public function materialRow(): array
    {
        return [
            'id' => $this->id,
            'item' => $this->item?->name,
            'unit' => $this->item?->unit,
            'quantity' => abs($this->quantity),
            'kind' => match (true) {
                $this->reference_type === ClientMaterialReturn::class => $this->quantity > 0 ? 'مرتجع' : 'تعديل مرتجع',
                $this->reference_type === DamageRecord::class => 'تالف',
                $this->type === self::TYPE_IN => 'وارد',
                $this->type === self::TYPE_TRANSFER => 'تحويل وارد',
                default => 'صرف',
            },
            'date' => $this->movement_date?->toDateString(),
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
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
