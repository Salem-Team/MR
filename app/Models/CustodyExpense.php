<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustodyExpense extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_method',
        'custody_id',
        'type',
        'expense_category',
        'amount',
        'description',
        'expense_date',
        'notes',
        'billed_to_client',
        'invoice_item_index',
        'documents',
        'created_by',
        'government_invoice_id',
        'cost_center_id',
        'account_id',
        'analysis_id',
        'status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'journal_entry_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
        'billed_to_client' => 'boolean',
        'invoice_item_index' => 'integer',
        'documents' => 'array', // JSON array of document paths
    ];

    protected static function boot()
    {
        parent::boot();

        $refreshCustodyTotals = static function (self $expense): void {
            // Resolve by FK without tenant scope: custody may have tenant_id null while request scope expects default tenant
            $custody = Custody::withoutGlobalScope('tenant')->find($expense->custody_id);
            $custody?->updateTotalExpenses();
        };

        static::created(function ($expense) use ($refreshCustodyTotals) {
            $refreshCustodyTotals($expense);
        });

        static::updated(function ($expense) use ($refreshCustodyTotals) {
            $refreshCustodyTotals($expense);
        });

        static::deleted(function ($expense) use ($refreshCustodyTotals) {
            $refreshCustodyTotals($expense);
        });
    }

    /**
     * Get the custody
     */
    public function custody(): BelongsTo
    {
        return $this->belongsTo(Custody::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\ChartOfAccount::class, 'account_id');
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\AccountAnalysis::class);
    }

    /**
     * Get creator
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * الفاتورة الحكومية المُنشأة من هذا المصروف
     */
    public function governmentInvoice(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\GovernmentInvoice::class, 'government_invoice_id');
    }

    /**
     * Get documents
     */
    public function documents(): HasMany
    {
        return $this->hasMany(CustodyDocument::class);
    }

    /**
     * تسمية النوع: رسوم أو أتعاب/مصروفات
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type ?? 'expenses') {
            'fees' => 'رسوم',
            'expenses' => 'أتعاب / مصروفات',
            default => 'أتعاب / مصروفات',
        };
    }

    /**
     * تسمية صنف المصروف: رسوم، مواصلات، أخرى
     */
    public function getExpenseCategoryLabelAttribute(): string
    {
        return match ($this->expense_category ?? 'other') {
            'fees' => 'رسوم',
            'transportation' => 'مواصلات',
            'other' => 'أخرى',
            default => 'أخرى',
        };
    }
}
