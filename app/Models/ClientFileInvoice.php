<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientFileInvoice extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const STATUS_DRAFT      = 'draft';
    public const STATUS_SENT       = 'sent';
    public const STATUS_PAID       = 'paid';
    public const STATUS_CANCELLED  = 'cancelled';
    public const STATUS_PARTIAL    = 'partially_paid';

    protected $fillable = [
        'tenant_id',
        'client_file_id',
        'invoice_number',
        'fees_total',
        'honorarium_total',
        'total_amount',
        'paid_amount',
        'status',
        'invoice_date',
        'due_date',
        'notes',
        'created_by',
        'sent_at',
        'paid_at',
    ];

    protected $casts = [
        'fees_total'      => 'decimal:2',
        'honorarium_total'=> 'decimal:2',
        'total_amount'    => 'decimal:2',
        'paid_amount'     => 'decimal:2',
        'invoice_date'    => 'date',
        'due_date'        => 'date',
        'sent_at'         => 'datetime',
        'paid_at'         => 'datetime',
    ];

    protected $appends = ['status_label', 'status_color', 'remaining_amount', 'payment_percent'];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $invoice) {
            if (! $invoice->invoice_number) {
                $invoice->invoice_number = static::generateInvoiceNumber($invoice);
            }
            $invoice->total_amount = round(
                (float) $invoice->fees_total + (float) $invoice->honorarium_total,
                2
            );
        });

        static::saving(function (self $invoice) {
            $invoice->total_amount = round(
                (float) $invoice->fees_total + (float) $invoice->honorarium_total,
                2
            );
        });
    }

    public static function generateInvoiceNumber(self $invoice): string
    {
        $year = now()->year;
        $prefix = "INV-FILE-{$year}-";
        $last = static::withTrashed()
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('invoice_number');
        $seq = 1;
        if ($last) {
            $parts = explode('-', $last);
            $seq = ((int) end($parts)) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function clientFile(): BelongsTo
    {
        return $this->belongsTo(ClientFile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClientFileInvoicePayment::class, 'client_file_invoice_id')->orderBy('payment_date');
    }

    /**
     * يُعيد حساب paid_amount من مجموع الدفعات ويُحدّث حالة الفاتورة تلقائياً.
     */
    public function recalculatePaidAmount(): void
    {
        $paid  = (float) $this->payments()->sum('amount');
        $total = (float) $this->total_amount;

        if ($paid <= 0) {
            $newStatus = in_array($this->status, [self::STATUS_PAID, self::STATUS_PARTIAL])
                ? self::STATUS_SENT
                : $this->status;
        } elseif ($paid >= $total) {
            $newStatus = self::STATUS_PAID;
        } else {
            $newStatus = self::STATUS_PARTIAL;
        }

        $this->updateQuietly([
            'paid_amount' => round($paid, 2),
            'status'      => $newStatus,
            // تعيين paid_at عند الدفع الكامل؛ مسحه عند التراجع
            'paid_at'     => $newStatus === self::STATUS_PAID
                ? ($this->paid_at ?? now())
                : null,
        ]);
    }

    public function getRemainingAmountAttribute(): float
    {
        return max(0, round((float) $this->total_amount - (float) $this->paid_amount, 2));
    }

    public function getPaymentPercentAttribute(): int
    {
        if ((float) $this->total_amount <= 0) {
            return 0;
        }

        return (int) min(100, round(((float) $this->paid_amount / (float) $this->total_amount) * 100));
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT    => 'مسودة',
            self::STATUS_SENT     => 'مُرسلة',
            self::STATUS_PARTIAL  => 'مدفوعة جزئياً',
            self::STATUS_PAID     => 'مدفوعة',
            self::STATUS_CANCELLED=> 'ملغاة',
            default               => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT    => 'warning',
            self::STATUS_SENT     => 'info',
            self::STATUS_PARTIAL  => 'orange',
            self::STATUS_PAID     => 'success',
            self::STATUS_CANCELLED=> 'error',
            default               => 'default',
        };
    }
}
