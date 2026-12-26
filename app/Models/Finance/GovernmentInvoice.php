<?php

namespace App\Models\Finance;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class GovernmentInvoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'government_entity',
        'items',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'total',
        'currency',
        'status',
        'invoice_date',
        'due_date',
        'description',
        'notes',
        'created_by',
        'custody_id',
        'custody_expense_id',
        'employee_id',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'invoice_date' => 'date',
            'due_date' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = static::generateInvoiceNumber();
            }
            if (empty($invoice->created_by)) {
                $invoice->created_by = auth()->id();
            }
        });
    }

    public static function generateInvoiceNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $last = static::withTrashed()->whereYear('created_at', $year)->orderBy('id', 'desc')->first();

        if ($last && preg_match('/GOV-(\d+)-(\d+)/', $last->invoice_number ?? '', $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return 'GOV-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function getAmountAttribute(): float
    {
        return (float) $this->total;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'employee_id');
    }

    public function custody(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Custody::class, 'custody_id');
    }

    public function custodyExpense(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CustodyExpense::class, 'custody_expense_id');
    }

    public function getSourceLabelAttribute(): string
    {
        return $this->source === 'custody' ? 'من عهدة' : 'يدوي';
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('government_entity', 'like', "%{$search}%");
        });
    }

    public function scopeOfStatus($query, ?string $status)
    {
        if (! $status) {
            return $query;
        }

        return $query->where('status', $status);
    }
}
