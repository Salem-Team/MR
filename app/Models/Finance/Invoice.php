<?php

namespace App\Models\Finance;

use App\Models\Client;
use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class Invoice extends Model
{
    use \App\Models\Concerns\HasExchangeRate;
    use \App\Models\Concerns\SavesWithLedger;
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'cost_center_id',
        'tenant_id',
        'invoice_number',
        'client_id',
        'client_name',
        'client_email',
        'client_phone',
        'client_address',
        'is_tax_invoice',
        'client_tax_number',
        'client_commercial_register',
        'retention_percent',
        'contract_id', // العقد المرتبط بالفاتورة
        'project_id',  // المشروع المرتبط بالفاتورة
        'items',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'total',
        'currency',
        'status',
        'invoice_date',
        'due_date',
        'paid_date',
        'description',
        'notes',
        'created_by',
        'sent_at',
        'fiscal_period_id',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'is_tax_invoice' => 'boolean',
            'seller' => 'array',
            'retention_percent' => 'decimal:2',
            'retention_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'invoice_date' => 'date',
            'due_date' => 'date',
            'paid_date' => 'date',
            'sent_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function scopeForFinanceContext(Builder $query): void
    {
        $query->withoutGlobalScope('tenant');
        $tid = ChartOfAccount::financeTenantId();
        $table = $query->getModel()->getTable();
        if ($tid !== null && Schema::hasColumn($table, 'tenant_id')) {
            $query->where(function ($w) use ($table, $tid) {
                $w->where($table.'.tenant_id', $tid)->orWhereNull($table.'.tenant_id');
            });
        }
    }

    public static function existsInFinanceContextRule(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('invoices', 'id')->where(function ($query) {
            $query->whereNull('deleted_at');
            $tid = ChartOfAccount::financeTenantId();
            if ($tid !== null && Schema::hasColumn('invoices', 'tenant_id')) {
                $query->where(function ($q) use ($tid) {
                    $q->where('tenant_id', $tid)->orWhereNull('tenant_id');
                });
            }
        });
    }

    /**
     * Get the client that owns the invoice
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Client::class);
    }

    /**
     * Get the user who created the invoice
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the contract related to this invoice
     * العقد المرتبط بهذه الفاتورة
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Contract::class);
    }

    /**
     * Get the project related to this invoice
     * المشروع المرتبط بهذه الفاتورة
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Project::class);
    }

    /**
     * Get the payments for this invoice
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /** مجموع إشعارات الائتمان المطبقة: تخصم من المتبقي المطلوب تحصيله */
    public function creditedAmount(?int $exceptNoteId = null): float
    {
        return round((float) $this->creditNotes()->where('status', 'applied')->whereKeyNot($exceptNoteId ?? 0)->sum('amount'), 2);
    }

    /** يضيف credited_total (الإشعارات المطبقة) للقوائم والتقارير بدون N+1 */
    public function scopeWithCredited(Builder $query, ?Carbon $asOf = null): Builder
    {
        return $query->withSum(['creditNotes as credited_total' => fn ($q) => $q->where('status', 'applied')
            ->when($asOf, fn ($n) => $n->whereDate('issue_date', '<=', $asOf))], 'amount');
    }

    /** ما يظهر تحت إجمالي الفاتورة: الإشعارات المطبقة والمدفوع والمطلوب. الإجمالي المخزن لا يتغير. */
    public function settlement(): array
    {
        $notes = $this->creditNotes()->where('status', 'applied')->orderBy('id')->get(['credit_note_number', 'amount'])
            ->map(fn ($n) => ['number' => $n->credit_note_number, 'amount' => (float) $n->amount]);
        $paid = round((float) $this->payments()->completed()->sum('amount'), 2);

        return [
            'credit_notes' => $notes->all(),
            'paid' => $paid,
            'amount_due' => round(max(0, (float) $this->total - $notes->sum('amount') - $paid), 2),
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the attachments (images/PDFs) for this invoice
     * مرفقات الفاتورة (صور الفواتير - اختياري)
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(InvoiceAttachment::class);
    }

    /**
     * Get the journal entries for this invoice
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'reference_id')
            ->where('reference_type', 'invoice');
    }

    /**
     * Get the fiscal period
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = $invoice->is_tax_invoice ? \App\Support\TaxInvoice::nextNumber() : static::generateInvoiceNumber();
            }
            if (empty($invoice->created_by)) {
                $invoice->created_by = auth()->id() ?? null;
            }
            if (empty($invoice->project_id) && $invoice->contract_id) {
                $invoice->project_id = \App\Models\Contract::withoutGlobalScopes()->whereKey($invoice->contract_id)->value('project_id');
            }
            if (empty($invoice->invoice_date)) {
                $invoice->invoice_date = now();
            }
            if (! empty($invoice->items) && empty($invoice->subtotal)) {
                $invoice->calculateTotals();
            }
        });

        static::created(function ($invoice) {
            // Note: We only deal with service invoices (contracts/services), not purchase invoices or products
            // ملاحظة: نتعامل فقط مع فواتير الخدمات (العقود/الخدمات)، وليس فواتير المشتريات أو المنتجات

        });

        // القيد يتبع الحالة والإجمالي من أي مسار (إنشاء، تعديل، دفعة، حذف)
        static::saved(function ($invoice) {
            if ($invoice->wasRecentlyCreated || $invoice->wasChanged(['status', 'total', 'cost_center_id', 'project_id', 'client_id', 'invoice_date', 'tax_amount', 'exchange_rate', ...($invoice->is_tax_invoice ? ['subtotal', 'retention_amount'] : [])])) {
                event(new \App\Events\Finance\InvoiceCreated($invoice));
            }
            if (! $invoice->wasRecentlyCreated && $invoice->wasChanged('exchange_rate')) {
                app(\App\Services\Finance\AutoEntryService::class)->repostInvoiceSettlements($invoice);
            }
        });

        static::deleted(function ($invoice) {
            event(new \App\Events\Finance\InvoiceCreated($invoice));
        });

        // قيمة فاتورة المستخلص من المستخلص نفسه: تتغير بإلغائه فقط
        $guard = function ($invoice) {
            if ($invoice->progress_claim_id && ProgressClaim::whereKey($invoice->progress_claim_id)->where('status', 'approved')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'هذه فاتورة مستخلص معتمد؛ عدّلها بإلغاء المستخلص وإصدار غيره']);
            }
        };
        static::deleting($guard);
        static::updating(function ($invoice) use ($guard) {
            if ($invoice->isDirty(['total', 'client_id', 'project_id']) || ($invoice->isDirty('status') && in_array($invoice->status, ['draft', 'cancelled'], true))) {
                $guard($invoice);
            }
        });

        // الفاتورة الضريبية بعد إصدارها لا تُعدَّل ولا تُحذف: تُلغى وتصدر غيرها، أو يصدر لها إشعار دائن
        $issued = fn ($invoice) => $invoice->is_tax_invoice && $invoice->getOriginal('status') !== 'draft';
        $locked = fn () => throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'الفاتورة الضريبية الصادرة لا تُعدَّل ولا تُحذف؛ ألغِها وأصدر غيرها، أو سجّل لها إشعار ائتمان']);
        static::deleting(fn ($invoice) => $issued($invoice) ? $locked() : null);
        static::updating(function ($invoice) use ($issued, $locked) {
            if ($issued($invoice) && ($invoice->isDirty([
                'client_id', 'client_name', 'client_address', 'client_tax_number', 'client_commercial_register', 'items', 'subtotal',
                'tax_rate', 'tax_amount', 'retention_percent', 'retention_amount', 'total', 'currency', 'invoice_date', 'invoice_number',
            ]) || $invoice->status === 'draft' || ($invoice->isDirty('status') && $invoice->getOriginal('status') === 'cancelled'))) {
                $locked();
            }
        });
        // المدفوعات والإشعارات بعملة الفاتورة، فلا تتغير من تحتها
        static::updating(function ($invoice) {
            if ($invoice->isDirty('currency') && ($invoice->payments()->exists() || $invoice->creditNotes()->exists())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['currency' => 'لا يمكن تغيير عملة فاتورة عليها مدفوعات أو إشعارات ائتمان']);
            }
        });
        // بيانات المنشأة تتبع الإعدادات حتى الإصدار ثم تثبت
        static::saving(function ($invoice) {
            if ($invoice->is_tax_invoice && (! $invoice->exists || $invoice->getOriginal('status') === 'draft')) {
                $invoice->seller = \App\Support\TaxInvoice::seller();
            }
        });

        static::updating(function ($invoice) {
            if ($invoice->isDirty('items')) {
                $invoice->calculateTotals();
            }
        });
    }

    /**
     * Generate unique invoice number (Phase 13: lockForUpdate on MySQL/PgSQL to prevent duplicate under concurrency).
     * SQLite does not support row locking; unique index on invoice_number is the safeguard.
     */
    public static function generateInvoiceNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $prefix = (string) \App\Models\ModuleSetting::get('accounting.invoice_prefix', 'INV-');
        $query = static::withTrashed()->whereYear('created_at', $year)->where('invoice_number', 'like', $prefix.$year.'-%')->orderBy('id', 'desc');
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
            $query->lockForUpdate();
        }
        $lastInvoice = $query->first();

        if ($lastInvoice && preg_match('/'.preg_quote($prefix, '/').'(\d+)-(\d+)/', $lastInvoice->invoice_number, $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function calculateTotals(): void
    {
        $items = $this->items ?? [];
        $subtotal = 0;

        foreach ($items as $item) {
            $quantity = floatval($item['quantity'] ?? 0);
            $rate = floatval($item['rate'] ?? 0);
            $amount = $this->is_tax_invoice ? round($quantity * $rate, 2) : $quantity * $rate;
            $subtotal += $amount;
            $item['amount'] = $amount;
        }

        $this->subtotal = $subtotal;
        $this->tax_amount = ($subtotal * ($this->tax_rate ?? 0)) / 100;
        if ($this->is_tax_invoice) {
            $this->tax_amount = round($subtotal * ($this->tax_rate ?? 0) / 100, 2);
            $this->retention_amount = round($subtotal * ($this->retention_percent ?? 0) / 100, 2);
        }
        // محتجز الضمان يُخصم من المطلوب الآن فقط، والضريبة على كامل القيمة
        $this->total = $subtotal + $this->tax_amount - ($this->retention_amount ?? 0);
    }

    /**
     * Note: We don't use inventory items - we only deal with service invoices
     * ملاحظة: لا نستخدم عناصر المخزون - نتعامل فقط مع فواتير الخدمات
     * This method is kept for backward compatibility but will always return empty
     * هذه الطريقة محفوظة للتوافق مع الإصدارات السابقة لكنها ستعيد دائماً فارغة
     */
    public function inventoryItems(): HasMany
    {
        // Return empty relationship - we don't deal with products/inventory
        // إرجاع علاقة فارغة - لا نتعامل مع المنتجات/المخزون
        return $this->hasMany(\App\Models\InventoryItem::class)->whereRaw('1 = 0');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeSent($query)
    {
        return $query->where('status', 'sent');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue')
            ->orWhere(function ($q) {
                $q->where('status', 'sent')
                    ->whereDate('due_date', '<', Carbon::today());
            });
    }

    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeForClient($query, int $clientId)
    {
        return $query->where('client_id', $clientId);
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('client_name', 'like', "%{$search}%")
                ->orWhere('client_email', 'like', "%{$search}%");
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'sent' => 'مرسلة',
            'paid' => 'مدفوعة',
            'overdue' => 'متأخرة',
            'cancelled' => 'ملغاة',
            'partially_paid' => 'مدفوعة جزئياً',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'bg-gray-100 text-gray-800',
            'sent' => 'bg-blue-100 text-blue-800',
            'paid' => 'bg-green-100 text-green-800',
            'overdue' => 'bg-red-100 text-red-800',
            'cancelled' => 'bg-gray-100 text-gray-800',
            'partially_paid' => 'bg-yellow-100 text-yellow-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status === 'sent' && $this->due_date && Carbon::parse($this->due_date)->isPast();
    }

    /**
     * Total amount paid (from payments) for this invoice.
     */
    public function getPaidAmountAttribute(): float
    {
        return (float) $this->payments()->completed()->sum('amount');
    }

    public function markAsPaid(): bool
    {
        // Mark invoice as paid and record payment date
        // تحديد الفاتورة كمدفوعة وتسجيل تاريخ الدفع
        return $this->update([
            'status' => 'paid',
            'paid_date' => now(),
        ]);

        // Note: No inventory handling - we only deal with service invoices
        // ملاحظة: لا يوجد معالجة للمخزون - نتعامل فقط مع فواتير الخدمات
    }

    public function markAsSent(): bool
    {
        return $this->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
