<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Payment extends Model
{
    use \App\Models\Concerns\HasExchangeRate;
    use \App\Models\Concerns\SavesWithLedger;
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'cost_center_id',
        'counter_account_id',
        'tenant_id',
        'payment_number',
        'invoice_id',
        'client_id',
        'client_name',
        'invoice_number',
        'amount',
        'currency',
        'payment_date',
        'payment_method',
        'status',
        'reference_number',
        'description',
        'transaction_id',
        'notes',
        'idempotency_key',
        'created_by',
        'processed_at',
        'fiscal_period_id',
        'bank_account_id',
        'custody_id',
        'is_advance',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'processed_at' => 'datetime',
        'is_advance' => 'boolean',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($payment) {
            if (empty($payment->payment_number)) {
                $payment->payment_number = static::generatePaymentNumber();
            }
            if (empty($payment->created_by)) {
                $payment->created_by = auth()->id();
            }
            if (empty($payment->payment_date)) {
                $payment->payment_date = now();
            }
            if (empty($payment->status)) {
                $payment->status = 'pending';
            }
        });

        static::saving(function (Payment $payment) {
            // تحصيل الفاتورة على ذمة العميل، والدفعة المقدمة على حسابها: لا حساب مقابل معهما
            if ($payment->invoice_id || $payment->is_advance) {
                $payment->counter_account_id = null;
            }
            $payment->assertFeeRules();
            $payment->assertInvoiceCurrency();
            $payment->assertWithinInvoiceRemaining();
        });

        // حالة الفاتورة ورصيد البنك يتبعان المكتمل فقط، من أي مسار حفظ
        static::saved(function (Payment $payment) {
            if ($payment->ledgerChanged()) {
                if ($payment->getOriginal('status') === 'completed') {
                    self::moveBankBalance($payment->getOriginal('bank_account_id'), (float) $payment->getOriginal('amount'), 'subtract', (float) $payment->getOriginal('exchange_rate'));
                }
                if ($payment->status === 'completed') {
                    self::moveBankBalance($payment->bank_account_id, (float) $payment->amount, 'add', $payment->rate());
                }
                foreach (array_unique(array_filter([$payment->invoice_id, $payment->getOriginal('invoice_id')])) as $invoiceId) {
                    self::syncInvoiceStatus((int) $invoiceId);
                }
            }
            if ($payment->status !== 'completed') {
                app(\App\Services\ClientWorkflowService::class)->reopenFee($payment);
            }
        });

        // الدفاتر تتبع الدفعة من أي مسار حفظ
        static::saved(function ($payment) {
            if ($payment->ledgerChanged()) {
                app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPayment($payment, true);
            }
        });

        // تحصيل شيك أُلغي من صفحة المدفوعات: الشيك يرجع تحت التحصيل
        static::updated(fn ($payment) => $payment->status !== 'completed' && Cheque::uncollect($payment->id));

        // تحصيل على العهدة: رصيد العهدة يتبع الدفعات المكتملة فقط
        static::saved(fn ($payment) => \App\Models\Custody::syncCollected($payment->custody_id, $payment->getOriginal('custody_id')));
        static::restored(function (Payment $payment) {
            \App\Models\Custody::syncCollected($payment->custody_id);
            if ($payment->status === 'completed') {
                self::moveBankBalance($payment->bank_account_id, (float) $payment->amount, 'add', $payment->rate());
                self::syncInvoiceStatus($payment->invoice_id);
            }
        });

        static::deleted(function (Payment $payment) {
            app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPayment($payment, true); // المحذوف يُعكس قيده
            Cheque::uncollect($payment->id);
            \App\Models\Custody::syncCollected($payment->custody_id);
            if ($payment->status === 'completed') {
                self::moveBankBalance($payment->bank_account_id, (float) $payment->amount, 'subtract', $payment->rate());
                self::syncInvoiceStatus($payment->invoice_id);
            }
            app(\App\Services\ClientWorkflowService::class)->reopenFee($payment);
        });
    }

    /** دفعة رسوم المعاينة أو عرض 3D أو مبلغ مرحلة (يسجلها مسار رحلة العميل بمفتاح ثابت). */
    public function isJourneyFee(): bool
    {
        return (bool) preg_match('/^(visit-fee|price-3d|stage-amount)-\d+/', (string) $this->idempotency_key);
    }

    private function assertFeeRules(): void
    {
        if (! $this->exists || ! $this->isJourneyFee()) {
            return;
        }
        if ($this->isDirty('amount')) {
            throw ValidationException::withMessages(['amount' => 'لا يمكن تعديل مبلغ مسجل من رحلة العميل من هنا. ألغِ الدفعة ثم أكد الاستلام من جديد.']);
        }
        if ($this->status === 'completed' && str_contains((string) $this->idempotency_key, ':void:')) {
            throw ValidationException::withMessages(['status' => 'هذه الدفعة أُلغيت وأُعيد فتح تأكيد الاستلام؛ سجّل الاستلام من رحلة العميل بدلاً من إعادة تفعيلها.']);
        }
    }

    /** المتبقي وحالة الفاتورة يُحسبان بعملتها، فالدفعة عليها بنفس العملة. */
    private function assertInvoiceCurrency(): void
    {
        if (! $this->invoice_id || ($this->exists && ! $this->isDirty(['currency', 'invoice_id']))) {
            return;
        }
        $currency = Invoice::query()->whereKey($this->invoice_id)->value('currency');
        if ($currency && $currency !== ($this->currency ?: 'EGP')) {
            throw ValidationException::withMessages(['currency' => 'عملة الدفعة يجب أن تكون نفس عملة الفاتورة ('.$currency.')']);
        }
    }

    /** ما تسدده الدفعة من ذمة العميل بالجنيه: بسعر الفاتورة إن وُجدت، والفرق عن سعر القبض فروق عملة. */
    public function settledEgp(): float
    {
        return $this->invoice_id && $this->invoice ? $this->invoice->toEgp($this->amount) : $this->toEgp($this->amount);
    }

    private function assertWithinInvoiceRemaining(): void
    {
        if (! $this->invoice_id || ! in_array($this->status, ['pending', 'processing', 'completed'], true)
            || ($this->exists && ! $this->isDirty(['amount', 'invoice_id', 'status']))) {
            return;
        }
        $invoice = Invoice::query()->whereKey($this->invoice_id)->lockForUpdate()->first();
        if (! $invoice) {
            return;
        }
        $paid = (float) $invoice->payments()->completed()->whereKeyNot($this->getKey() ?? 0)->sum('amount');
        $remaining = round(max(0, (float) $invoice->total - $invoice->creditedAmount() - $paid), 2);
        if (round((float) $this->amount, 2) > $remaining) {
            throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتبقي على الفاتورة ('.number_format($remaining, 2).').']);
        }
    }

    public static function syncInvoiceStatus(?int $invoiceId): void
    {
        $invoice = $invoiceId ? Invoice::find($invoiceId) : null;
        if (! $invoice || $invoice->status === 'cancelled') {
            return;
        }
        $paid = round((float) $invoice->payments()->completed()->sum('amount'), 2);
        if ($paid > 0) {
            $invoice->update(['status' => $paid >= round((float) $invoice->total - $invoice->creditedAmount(), 2) ? 'paid' : 'partially_paid']);
        } elseif ($invoice->status !== 'draft' && ($credited = $invoice->creditedAmount()) > 0 && $credited >= round((float) $invoice->total, 2)) {
            $invoice->update(['status' => 'paid']); // الإشعارات غطت الفاتورة كلها
        } elseif (in_array($invoice->status, ['paid', 'partially_paid'], true)) {
            $invoice->update(['status' => 'sent']);
        }
    }

    private static function moveBankBalance(int|string|null $bankAccountId, float $amount, string $type, float $rate): void
    {
        if ($bankAccountId && $bank = BankAccount::find($bankAccountId)) {
            $bank->updateBalance($bank->inOwnCurrency($amount, $rate), $type);
        }
    }

    /** هل يغيّر هذا الحفظ ما يجب أن يكون في الدفاتر؟ (تُستدعى قبل الحفظ أو داخل حدث saved) */
    public function ledgerChanged(): bool
    {
        $live = $this->status === 'completed';

        return $live !== ($this->getOriginal('status') === 'completed')
            || ($live && $this->isDirty(['amount', 'exchange_rate', 'currency', 'payment_date', 'bank_account_id', 'invoice_id', 'custody_id', 'cost_center_id', 'client_id', 'is_advance', 'counter_account_id']));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** الحساب المقابل لتحصيل بلا فاتورة؛ الفارغ = الإيرادات. */
    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    public function custody(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Custody::class);
    }

    /**
     * Get the journal entries for this payment
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'reference_id')
            ->where('reference_type', 'payment');
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'cash' => 'نقدي',
            'bank_transfer' => 'تحويل بنكي',
            'instapay' => 'إنستاباي',
            'credit_card' => 'بطاقة ائتمانية',
            'cheque' => 'شيك',
            'online' => 'دفع إلكتروني',
            'custody' => 'على العهدة',
            'other' => 'أخرى',
            default => 'غير محدد',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'processing' => 'قيد المعالجة',
            'completed' => 'مكتمل',
            'failed' => 'فشل',
            'cancelled' => 'ملغي',
            'refunded' => 'مسترد',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'bg-yellow-100 text-yellow-800',
            'processing' => 'bg-blue-100 text-blue-800',
            'completed' => 'bg-green-100 text-green-800',
            'failed' => 'bg-red-100 text-red-800',
            'cancelled' => 'bg-gray-100 text-gray-800',
            'refunded' => 'bg-orange-100 text-orange-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Single round-trip for payments index stats (replaces N× COUNT queries per request).
     *
     * @return array{total: int, pending: int, processing: int, completed: int, failed: int, cancelled: int, refunded: int}
     */
    public static function aggregateStatusStats(): array
    {
        $row = static::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'refunded' THEN 1 ELSE 0 END) as refunded")
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'processing' => (int) ($row->processing ?? 0),
            'completed' => (int) ($row->completed ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
            'refunded' => (int) ($row->refunded ?? 0),
        ];
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeForClient($query, int $clientId)
    {
        return $query->where('client_id', $clientId);
    }

    public function scopeForInvoice($query, int $invoiceId)
    {
        return $query->where('invoice_id', $invoiceId);
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('payment_number', 'like', "%{$search}%")
                ->orWhere('reference_number', 'like', "%{$search}%")
                ->orWhere('client_name', 'like', "%{$search}%")
                ->orWhere('invoice_number', 'like', "%{$search}%");
        });
    }

    public static function generatePaymentNumber(): string
    {
        $year = now()->format('Y');
        $prefix = (string) \App\Models\ModuleSetting::get('accounting.payment_prefix', 'PAY-');
        $lastPayment = static::withTrashed()->whereYear('created_at', $year)->where('payment_number', 'like', $prefix.$year.'-%')->orderBy('id', 'desc')->first();

        if ($lastPayment && preg_match('/'.preg_quote($prefix, '/').'(\d+)-(\d+)/', $lastPayment->payment_number ?? '', $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
