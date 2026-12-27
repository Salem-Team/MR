<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PriceQuote extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'quote_number',
        'client_id',
        'client_name',
        'client_email',
        'client_phone',
        'client_address',
        'columns',
        'items',
        'tax_enabled',
        'tax_mode',
        'document_tax_rate',
        'subtotal',
        'tax_amount',
        'total',
        'currency',
        'status',
        'quote_date',
        'expiry_date',
        'description',
        'notes',
        'offer',
        'created_by',
        'import_source',
        'import_legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'items' => 'array',
            'offer' => 'array',
            'tax_enabled' => 'boolean',
            'document_tax_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'quote_date' => 'date',
            'expiry_date' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PriceQuote $quote): void {
            if (empty($quote->quote_number)) {
                $quote->quote_number = static::generateQuoteNumber();
            }
            if (empty($quote->created_by)) {
                $quote->created_by = auth()->id();
            }
        });
        static::created(fn (PriceQuote $quote) => rescue(fn () => \App\Models\Deal::linkOpen($quote)));
    }

    public static function generateQuoteNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $base = (string) \App\Models\ModuleSetting::get('estimation.price_quote_prefix', 'PSQ-');
        $prefix = $base.$year.'-';
        // quote_number is unique across all tenants and includes soft-deleted rows
        $last = static::withTrashed()
            ->withoutGlobalScope('tenant')
            ->where('quote_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('quote_number');

        $sequence = 1;
        if ($last && preg_match('/^'.preg_quote($base, '/').'(\d{4})-(\d+)$/', $last, $m) && $m[1] === $year) {
            $sequence = (int) $m[2] + 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function getAmountAttribute(): float
    {
        return (float) $this->total;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /** العقد النشط المرتبط بهذا العرض (إن وُجد ولم يُحذف) */
    public function contract(): HasOne
    {
        return $this->hasOne(\App\Models\Contract::class, 'price_quote_id');
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('quote_number', 'like', "%{$search}%")
                ->orWhere('client_name', 'like', "%{$search}%");
        });
    }

    public function scopeOfStatus($query, ?string $status)
    {
        if (! $status) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeForClient($query, ?int $clientId)
    {
        if (! $clientId) {
            return $query;
        }

        return $query->where('client_id', $clientId);
    }
}
