<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Finance\ChartOfAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class Client extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_PROSPECT = 'prospect';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'company',
        'activity_type',
        'email',
        'phone',
        'address',
        'website',
        'tax_number',
        'status',
        'notes',
        'follow_up_at',
        'lead_status_id',
        'source',
        'loss_reason',
        'assigned_to',
        'project_names',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'is_qualified' => 'boolean',
            'qualified_at' => 'datetime',
            'sort_order' => 'integer',
            'project_names' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Client $client) {
            if ($client->sort_order === null || (int) $client->sort_order === 0) {
                $max = static::query()->max('sort_order');
                $client->sort_order = $max === null ? 0 : (int) $max + 1;
            }
        });

        static::updated(function (Client $client) {
            if ($client->wasChanged('lead_status_id')) {
                AuditLog::log(self::class, $client->id, 'lead_status_changed', null,
                    ['lead_status_id' => $client->getOriginal('lead_status_id')],
                    ['lead_status_id' => $client->lead_status_id]);
            }
        });

        static::deleted(function () {
            static::resequenceSortOrders();
        });

        static::restored(function (Client $client) {
            $max = static::query()->max('sort_order');
            $client->sort_order = $max === null ? 0 : (int) $max + 1;
            $client->saveQuietly();
        });
    }

    public function leadStatus(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function qualifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qualified_by');
    }

    /** التأهيل علامة مستقلة عن حالة المتابعة — لا تغيّر lead_status_id. */
    public function qualify(?int $userId = null): void
    {
        $userId ??= auth()->id();
        $this->forceFill(['is_qualified' => true, 'qualified_at' => now(), 'qualified_by' => $userId])->save();
        AuditLog::log(self::class, $this->id, 'qualified', $userId);
    }

    /**
     * إعادة ترقيم العملاء غير المحذوفين: 0، 1، 2… حسب الترتيب الحالي ثم المعرف.
     */
    public static function resequenceSortOrders(): void
    {
        $ids = static::query()->orderBy('sort_order')->orderBy('id')->pluck('id');
        $ord = 0;
        DB::transaction(function () use ($ids, &$ord) {
            foreach ($ids as $id) {
                DB::table('clients')->where('id', $id)->update(['sort_order' => $ord++]);
            }
        });
    }

    /**
     * ترتيب سجل العملاء الرسمي: نفس ترتيب صفحة العملاء (رقم العميل) — يُستخدم في كل القوائم المنسدلة.
     */
    public function scopeRegistryOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * رقم العميل المعروض (1-based) — نفس الرقم المستخدم في التصدير.
     */
    public function getClientNumberAttribute(): int
    {
        return (int) ($this->sort_order ?? 0) + 1;
    }

    /**
     * Same visibility as finance COA pickers: tenant rows + legacy tenant_id null (shared-DB SaaS).
     * Drops the strict tenant global scope for this query only.
     */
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
        return Rule::exists('clients', 'id')->where(function ($query) {
            $query->whereNull('deleted_at');
            $tid = ChartOfAccount::financeTenantId();
            if ($tid !== null && Schema::hasColumn('clients', 'tenant_id')) {
                $query->where(function ($q) use ($tid) {
                    $q->where('tenant_id', $tid)->orWhereNull('tenant_id');
                });
            }
        });
    }

    public static function branchIdForClient(?int $clientId): ?int
    {
        if ($clientId === null) {
            return null;
        }

        $branchId = static::query()->whereKey($clientId)->value('branch_id');

        return $branchId !== null ? (int) $branchId : null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get client activity log
     */
    public function activities(): HasMany
    {
        return $this->hasMany(ClientActivity::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get client documents
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ClientDocument::class);
    }

    public function priceQuotes(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\PriceQuote::class, 'client_id');
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Estimate::class, 'client_id');
    }

    /**
     * Get invoices for this client
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Invoice::class);
    }

    /**
     * Get payments for this client
     */
    public function payments(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Payment::class);
    }

    /**
     * Get contracts for this client
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Get projects for this client
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Get client files (تسويات) for this client
     */
    public function clientFiles(): HasMany
    {
        return $this->hasMany(ClientFile::class);
    }

    /**
     * Get tickets for this client
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Scope: Filter active clients
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Scope: Filter inactive clients
     */
    public function scopeInactive($query)
    {
        return $query->where('status', self::STATUS_INACTIVE);
    }

    /**
     * Scope: Filter prospect clients
     */
    public function scopeProspect($query)
    {
        return $query->where('status', self::STATUS_PROSPECT);
    }

    /**
     * Scope: Search clients
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%");
        });
    }

    /**
     * عملاء له صلة عمل بالموظف عبر مشروع (مدير ملف، منشئ، أو عضو فريق).
     */
    public function scopeWhereAccessibleToEmployeeViaProjects(Builder $query, User $user): Builder
    {
        return $query->whereHas('projects', function ($p) use ($user) {
            $p->where(function ($p2) use ($user) {
                $p2->where('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id)
                    ->orWhereHas('teamMembers', fn ($tm) => $tm->where('users.id', $user->id));
            });
        });
    }

    public function isAccessibleToEmployeeViaProjects(User $user): bool
    {
        return $this->projects()
            ->where(function ($p) use ($user) {
                $p->where('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id)
                    ->orWhereHas('teamMembers', fn ($tm) => $tm->where('users.id', $user->id));
            })
            ->exists();
    }

    /**
     * Get client initials (for avatars)
     */
    public function getInitialsAttribute(): string
    {
        $words = explode(' ', $this->name);
        $initials = '';
        foreach ($words as $word) {
            if (! empty($word)) {
                $initials .= mb_substr($word, 0, 1);
            }
        }

        return mb_substr($initials, 0, 2);
    }

    /**
     * Get display name (company or name)
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->company ?: $this->name;
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'نشط',
            self::STATUS_INACTIVE => 'غير نشط',
            'pending' => 'قيد المراجعة',
            self::STATUS_PROSPECT => 'عميل محتمل',
            default => 'غير محدد',
        };
    }

    /**
     * Get status color class
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'success',
            self::STATUS_INACTIVE => 'error',
            'pending' => 'warning',
            self::STATUS_PROSPECT => 'info',
            default => 'secondary',
        };
    }
}
