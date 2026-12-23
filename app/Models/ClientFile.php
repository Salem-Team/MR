<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * @property \Carbon\Carbon|null $renewal_date
 * @property string|null $renewal_title
 * @property string|null $renewal_notes
 * @property int|null $renewal_calendar_event_id
 */

class ClientFile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'file_number',
        'client_id',
        'branch_id',
        'legal_entity',
        'ats',
        'period',
        'work_code',
        'qm',
        'activity',
        'client_phone',
        'phone_number',
        'funder_name',
        'funder_address',
        'mailing_address',
        'declaration_signature',
        'card_number',
        'notes',
        'created_by',
        'honorarium_amount',
        'honorarium_set_by',
        'honorarium_set_at',
        'honorarium_set_by_user_id',
        'honorarium_notes',
        'renewal_date',
        'renewal_title',
        'renewal_notes',
        'renewal_calendar_event_id',
        'renewal_week_before_notified_at',
        'renewal_due_notified_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'honorarium_amount' => 'decimal:2',
        'honorarium_set_at' => 'datetime',
        'renewal_date' => 'date',
        'renewal_week_before_notified_at' => 'datetime',
        'renewal_due_notified_at' => 'datetime',
    ];

    public const LEGAL_ENTITY_OPTIONS = [
        'جمعيه' => 'جمعية',
        'شركه' => 'شركة',
        'فردي' => 'فردي',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(SettlementEntry::class)->orderBy('entry_date')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function honorariumSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'honorarium_set_by_user_id');
    }

    public function renewalCalendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'renewal_calendar_event_id');
    }

    public function custodies(): HasMany
    {
        return $this->hasMany(Custody::class);
    }

    public function fileInvoices(): HasMany
    {
        return $this->hasMany(ClientFileInvoice::class)->orderByDesc('created_at');
    }

    /**
     * إجمالي الرسوم من كل عهد مرتبطة بالملف (expenses type = fees)
     */
    public function getTotalFeesFromCustodiesAttribute(): float
    {
        return (float) $this->custodies()
            ->join('custody_expenses', 'custodies.id', '=', 'custody_expenses.custody_id')
            ->where('custody_expenses.type', 'fees')
            ->whereNull('custody_expenses.deleted_at')
            ->where('custody_expenses.status', 'approved')
            ->sum('custody_expenses.amount');
    }

    /**
     * إجمالي مصروفات التشغيل من كل عهد مرتبطة بالملف (expenses type = expenses)
     */
    public function getTotalOperatingExpensesFromCustodiesAttribute(): float
    {
        return (float) $this->custodies()
            ->join('custody_expenses', 'custodies.id', '=', 'custody_expenses.custody_id')
            ->where('custody_expenses.type', 'expenses')
            ->whereNull('custody_expenses.deleted_at')
            ->where('custody_expenses.status', 'approved')
            ->sum('custody_expenses.amount');
    }

    /**
     * الرصيد الجاري = مجموع (أتعاب + رسوم - الدفعة) لجميع الحركات
     */
    public function getRunningBalanceAttribute(): float
    {
        return (float) $this->entries()->get()->reduce(function ($carry, $entry) {
            return $carry + $entry->fees + $entry->charges - $entry->payment;
        }, 0);
    }

    /**
     * رقم ملف تسوية جديد للسنة الحالية.
     * الافتراضي: تسلسل موحّد عبر كل الفروع.
     * عند تفعيل إعداد «إعادة الترقيم لكل فرع»: يبدأ من 0001 داخل الفرع.
     */
    public static function allocateNextFileNumber(?int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->year;
        $prefix = $year.'-';
        $perBranch = SystemSetting::resetFileNumberingPerBranch();

        $compute = static function () use ($branchId, $prefix, $perBranch): string {
            $query = static::query()
                ->withTrashed()
                ->where('file_number', 'like', $prefix.'%');

            if ($perBranch) {
                if ($branchId === null) {
                    $query->whereNull('branch_id');
                } else {
                    $query->where('branch_id', $branchId);
                }
            }

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
                $query->lockForUpdate();
            }

            $max = 0;
            foreach ($query->pluck('file_number') as $fileNumber) {
                if (! str_starts_with((string) $fileNumber, $prefix)) {
                    continue;
                }
                $max = max($max, (int) substr((string) $fileNumber, strlen($prefix)));
            }

            return $prefix.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        };

        if (DB::transactionLevel() > 0) {
            return $compute();
        }

        return (string) DB::transaction($compute);
    }

    /**
     * @deprecated استخدم {@see allocateNextFileNumber()}
     */
    public static function generateFileNumber(?int $branchId = null): string
    {
        return static::allocateNextFileNumber($branchId);
    }

    public static function resolveBranchIdFromClient(?int $clientId): ?int
    {
        return Client::branchIdForClient($clientId);
    }

    protected static function booted(): void
    {
        static::creating(function (ClientFile $file) {
            if ($file->branch_id === null) {
                $file->branch_id = static::resolveBranchIdFromClient(
                    $file->client_id !== null ? (int) $file->client_id : null
                );
            }
            if (empty($file->file_number)) {
                $file->file_number = static::allocateNextFileNumber($file->branch_id);
            }
        });

        static::updating(function (ClientFile $file) {
            if ($file->isDirty('client_id')) {
                $file->branch_id = static::resolveBranchIdFromClient(
                    $file->client_id !== null ? (int) $file->client_id : null
                );
            }
        });
    }
}
