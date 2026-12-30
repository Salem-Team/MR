<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PettyCash extends Model
{
    use \App\Models\Concerns\HasExchangeRate;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_method',
        'bank_account_id',
        'project_id',
        'cost_center_id',
        'expense_number',
        'expense_date',
        'description',
        'amount',
        'currency',
        'employee_name',
        'category',
        'receipt_notes',
        'receipt_file',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'reimbursed_by',
        'reimbursed_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'approved_at' => 'datetime',
            'reimbursed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Get the user who created the expense
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the user who approved the expense
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    /**
     * Get the user who reimbursed the expense
     */
    public function reimbursedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'reimbursed_by');
    }

    /**
     * Get the journal entries for this petty cash expense
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'reference_id')
            ->where('reference_type', 'petty_cash');
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($pettyCash) {
            if (empty($pettyCash->expense_number)) {
                $pettyCash->expense_number = static::generateExpenseNumber();
            }
            if (empty($pettyCash->created_by)) {
                $pettyCash->created_by = auth()->id();
            }
            if (empty($pettyCash->expense_date)) {
                $pettyCash->expense_date = now();
            }
        });
    }

    public static function generateExpenseNumber(): string
    {
        $year = now()->format('Y');
        $lastExpense = static::withTrashed()->whereYear('created_at', $year)->orderBy('id', 'desc')->first();

        if ($lastExpense && preg_match('/PC-(\d+)-(\d+)/', $lastExpense->expense_number, $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return 'PC-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeReimbursed($query)
    {
        return $query->where('status', 'reimbursed');
    }

    public function scopeOfCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeOfEmployee($query, string $employee)
    {
        return $query->where('employee_name', 'like', "%{$employee}%");
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('expense_number', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('employee_name', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%");
        });
    }

    // Accessors
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد المراجعة',
            'approved' => 'موافق عليه',
            'rejected' => 'مرفوض',
            'reimbursed' => 'تم السداد',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-green-100 text-green-800',
            'rejected' => 'bg-red-100 text-red-800',
            'reimbursed' => 'bg-blue-100 text-blue-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'food' => 'طعام ومشروبات',
            'supplies' => 'مستلزمات مكتبية',
            'transportation' => 'مواصلات',
            'communication' => 'اتصالات',
            'maintenance' => 'صيانة',
            'utilities' => 'خدمات',
            'other' => 'أخرى',
            default => $this->category ?? 'غير محدد',
        };
    }

    // Methods
    public function approve(int $userId): bool
    {
        return $this->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);
    }

    public function reject(int $userId, string $reason): bool
    {
        return $this->update([
            'status' => 'rejected',
            'approved_by' => $userId,
            'approved_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }

    public function reimburse(int $userId): bool
    {
        if ($this->status !== 'approved') {
            return false;
        }

        return $this->update([
            'status' => 'reimbursed',
            'reimbursed_by' => $userId,
            'reimbursed_at' => now(),
        ]);
    }
}
