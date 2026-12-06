<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BankAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'account_name',
        'bank_name',
        'account_number',
        'iban',
        'swift_code',
        'currency',
        'balance',
        'opening_balance',
        'status',
        'opening_date',
        'closing_date',
        'notes',
        'created_by',
        'account_id',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'opening_balance' => 'decimal:2',
            'opening_date' => 'date',
            'closing_date' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($bankAccount) {
            if (empty($bankAccount->created_by)) {
                $bankAccount->created_by = auth()->id();
            }
            if (empty($bankAccount->opening_date)) {
                $bankAccount->opening_date = now();
            }
            if (empty($bankAccount->balance) && ! empty($bankAccount->opening_balance)) {
                $bankAccount->balance = $bankAccount->opening_balance;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the chart of account linked to this bank account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /**
     * Get payments made from this bank account
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get expenses paid from this bank account
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    public function scopeOfCurrency($query, string $currency)
    {
        return $query->where('currency', $currency);
    }

    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('account_name', 'like', "%{$search}%")
                ->orWhere('bank_name', 'like', "%{$search}%")
                ->orWhere('account_number', 'like', "%{$search}%")
                ->orWhere('iban', 'like', "%{$search}%");
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'active' => 'نشط',
            'inactive' => 'غير نشط',
            'closed' => 'مغلق',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'active' => 'bg-green-100 text-green-800',
            'inactive' => 'bg-gray-100 text-gray-800',
            'closed' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Update balance (add or subtract)
     */
    public function updateBalance(float $amount, string $type = 'add'): bool
    {
        if ($type === 'add') {
            $this->balance += $amount;
        } else {
            $this->balance -= $amount;
        }

        return $this->save();
    }
}
