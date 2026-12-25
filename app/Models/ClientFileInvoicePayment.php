<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientFileInvoicePayment extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'cost_center_id',
        'tenant_id',
        'client_file_invoice_id',
        'client_file_id',
        'payment_number',
        'amount',
        'payment_date',
        'payment_method',
        'bank_account_id',
        'reference_number',
        'notes',
        'created_by',
        'journal_entry_id',
        'custody_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date:Y-m-d',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $payment) {
            if (! $payment->payment_number) {
                $payment->payment_number = static::generatePaymentNumber($payment);
            }
        });

        static::created(function (self $payment) {
            $payment->invoice?->recalculatePaidAmount();
        });

        static::deleted(function (self $payment) {
            $payment->invoice?->recalculatePaidAmount();
            Custody::syncCollected($payment->custody_id);
        });

        static::saved(fn (self $payment) => Custody::syncCollected($payment->custody_id, $payment->getOriginal('custody_id')));

        // Soft-delete restore must also re-sync totals
        static::restored(function (self $payment) {
            $payment->invoice?->recalculatePaidAmount();
        });
    }

    public static function generatePaymentNumber(self $payment): string
    {
        $year = now()->year;
        $prefix = "PAY-FILE-{$year}-";
        $last = static::withTrashed()
            ->where('payment_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('payment_number');
        $seq = 1;
        if ($last) {
            $parts = explode('-', $last);
            $seq = ((int) end($parts)) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ClientFileInvoice::class, 'client_file_invoice_id');
    }

    public function clientFile(): BelongsTo
    {
        return $this->belongsTo(ClientFile::class, 'client_file_id');
    }

    public function custody(): BelongsTo
    {
        return $this->belongsTo(Custody::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getMethodLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'cash'          => 'نقدي',
            'bank_transfer' => 'تحويل بنكي',
            'instapay' => 'إنستاباي',
            'cheque'        => 'شيك',
            'online'        => 'دفع إلكتروني',
            'custody'       => 'على العهدة',
            default         => 'أخرى',
        };
    }
}
