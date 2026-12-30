<?php

namespace App\Models\Finance;

use App\Models\Client;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Contract;
use App\Models\Project;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** مستخلص عميل أو مقاول باطن. لا أثر له في الدفاتر قبل الاعتماد، وبعده لا يُعدَّل بل يُلغى. */
class ProgressClaim extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const DIRECTIONS = ['client' => 'مستخلصات العملاء', 'subcontractor' => 'مستخلصات المقاولين'];

    public const STATUSES = ['draft' => 'مسودة', 'submitted' => 'مقدم للاعتماد', 'approved' => 'معتمد', 'cancelled' => 'ملغى'];

    protected $fillable = [
        'tenant_id', 'direction', 'number', 'project_id', 'contract_id', 'client_id', 'supplier_id', 'claim_date', 'due_date', 'status', 'items',
        'retention_percent', 'tax_percent', 'withholding_percent', 'advance_deduction', 'other_deductions', 'deductions_note', 'notes', 'created_by',
    ];

    protected $casts = [
        'claim_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'approved_at' => 'datetime', 'items' => 'array',
        'gross' => 'float', 'net' => 'float', 'retention_released' => 'float', 'advance_deduction' => 'float', 'other_deductions' => 'float',
        'retention_percent' => 'float', 'retention_amount' => 'float', 'tax_percent' => 'float', 'tax_amount' => 'float',
        'withholding_percent' => 'float', 'withholding_amount' => 'float',
    ];

    protected $attributes = ['status' => 'draft'];

    protected static function booted(): void
    {
        static::creating(function (self $claim) {
            $prefix = ($claim->direction === 'client' ? 'MC-' : 'SC-').now()->year.'-';
            // المحذوف داخل العد: رقمه لا يُعاد استخدامه
            $last = static::withoutGlobalScopes()->where('number', 'like', $prefix.'%')->orderByDesc('id')->value('number');
            $claim->number = $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
        });
        // الإجماليات تُحسب هنا فقط؛ لا تُقبل من النموذج
        static::saving(function (self $claim): void {
            $claim->calculate();
            if ($claim->direction === 'subcontractor' && $claim->net < 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'صافي مستخلص المقاول سالب: الخصومات أكبر من قيمة الأعمال']);
            }
        });
    }

    private function calculate(): void
    {
        $this->items = array_map(fn (array $i) => [
            'description' => $i['description'], 'unit' => $i['unit'] ?? null,
            'contract_quantity' => (float) ($i['contract_quantity'] ?? 0), 'previous_quantity' => (float) ($i['previous_quantity'] ?? 0),
            'quantity' => (float) $i['quantity'], 'unit_price' => (float) $i['unit_price'],
            'amount' => round((float) $i['quantity'] * (float) $i['unit_price'], 2),
        ], $this->items);
        $this->gross = round(array_sum(array_column($this->items, 'amount')), 2);
        foreach (['retention', 'tax', 'withholding'] as $part) {
            $this->{"{$part}_amount"} = round($this->gross * $this->{"{$part}_percent"} / 100, 2);
        }
        $this->net = round($this->gross + $this->tax_amount - $this->retention_amount - $this->withholding_amount
            - $this->advance_deduction - $this->other_deductions, 2);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    /** فاتورة المستخلص وفواتير الإفراج عن محتجزه (العملاء). */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** مستخلصات نفس الطرف في نفس المشروع. */
    public function scopeSeries(Builder $query, string $direction, ?int $projectId, ?int $supplierId): void
    {
        $query->where('direction', $direction)->where('project_id', $projectId)->where('status', '!=', 'cancelled')
            ->when($direction === 'subcontractor', fn ($q) => $q->where('supplier_id', $supplierId));
    }

    public function getPartyNameAttribute(): ?string
    {
        return $this->direction === 'client' ? $this->client?->name : $this->supplier?->name;
    }
}
