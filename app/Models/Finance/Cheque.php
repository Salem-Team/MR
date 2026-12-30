<?php

namespace App\Models\Finance;

use App\Models\Client;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** شيك وارد أو صادر. لا يُرحَّل ولا يغيّر ذمة إلا عند تحصيله/صرفه، والارتداد بعدها يعكس القيد. */
class Cheque extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const DIRECTIONS = ['incoming' => 'وارد', 'outgoing' => 'صادر'];

    public const STATUSES = [
        'in_hand' => 'في الخزينة', 'deposited' => 'تحت التحصيل', 'collected' => 'محصّل',
        'issued' => 'صادر لم يُصرف', 'cleared' => 'مصروف',
        'bounced' => 'مرتد', 'cancelled' => 'ملغى',
    ];

    /** الحالة الحالية => الحالات المسموح الانتقال إليها. */
    public const NEXT = [
        'in_hand' => ['deposited', 'collected', 'cancelled'], 'deposited' => ['collected', 'bounced', 'in_hand'], 'collected' => ['bounced'],
        'issued' => ['cleared', 'bounced', 'cancelled'], 'cleared' => ['bounced'],
        'bounced' => [], 'cancelled' => [],
    ];

    protected $fillable = [
        'tenant_id', 'direction', 'number', 'bank_name', 'bank_account_id', 'amount', 'issue_date', 'due_date', 'status', 'client_id', 'invoice_id',
        'supplier_id', 'party_name', 'account_id', 'project_id', 'cost_center_id', 'payment_id', 'supplier_payment_id', 'settled_at', 'notes', 'created_by',
    ];

    protected $casts = ['amount' => 'float', 'issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'settled_at' => 'date:Y-m-d'];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class)->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public static function uncollect(int $paymentId): void
    {
        static::withoutGlobalScopes()->where('payment_id', $paymentId)->update(['status' => 'deposited', 'payment_id' => null, 'settled_at' => null]);
    }

    public function getPartyAttribute(): ?string
    {
        return $this->client?->name ?? $this->supplier?->name ?? $this->party_name;
    }
}
