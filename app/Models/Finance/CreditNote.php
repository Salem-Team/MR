<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CreditNote extends Model
{
    use \App\Models\Concerns\HasExchangeRate;
    use \App\Models\Concerns\SavesWithLedger;
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'credit_note_number',
        'invoice_id',
        'client_id',
        'client_name',
        'invoice_number',
        'amount',
        'currency',
        'status',
        'issue_date',
        'reason',
        'description',
        'created_by',
        'approved_by',
        'approved_at',
        'rejected_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issue_date' => 'date',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($creditNote) {
            if (empty($creditNote->credit_note_number)) {
                $creditNote->credit_note_number = static::generateCreditNoteNumber();
            }
            if (empty($creditNote->created_by)) {
                $creditNote->created_by = auth()->id();
            }
            if (empty($creditNote->issue_date)) {
                $creditNote->issue_date = now();
            }
        });

        // الإشعار يخفض ذمة الفاتورة بسعرها هي
        static::saving(function ($creditNote) {
            if ($creditNote->invoice_id && (! $creditNote->exists || $creditNote->isDirty(['invoice_id', 'exchange_rate']))) {
                $creditNote->exchange_rate = Invoice::query()->whereKey($creditNote->invoice_id)->value('exchange_rate') ?? 1;
            }
        });

        static::updated(function ($creditNote) {
            if ($creditNote->wasChanged('status') && $creditNote->status === 'applied') {
                event(new \App\Events\CreditNoteApplied($creditNote));
                Payment::syncInvoiceStatus($creditNote->invoice_id);
            }
        });
    }

    public static function generateCreditNoteNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $lastCreditNote = static::withTrashed()->whereYear('created_at', $year)->orderBy('id', 'desc')->first();

        if ($lastCreditNote && preg_match('/CN-(\d+)-(\d+)/', $lastCreditNote->credit_note_number, $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return 'CN-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    /**
     * Journal entries created when credit note is applied (reduce AR and revenue).
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'reference');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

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

    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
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
            $q->where('credit_note_number', 'like', "%{$search}%")
                ->orWhere('client_name', 'like', "%{$search}%")
                ->orWhere('invoice_number', 'like', "%{$search}%");
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'pending' => 'قيد المراجعة',
            'approved' => 'موافق عليه',
            'rejected' => 'مرفوض',
            'applied' => 'مطبق',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'bg-gray-100 text-gray-800',
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-green-100 text-green-800',
            'rejected' => 'bg-red-100 text-red-800',
            'applied' => 'bg-blue-100 text-blue-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function markAsApproved(int $approvedById): bool
    {
        return $this->update([
            'status' => 'approved',
            'approved_by' => $approvedById,
            'approved_at' => now(),
        ]);
    }

    public function markAsRejected(?string $reason = null): bool
    {
        return $this->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }
}
