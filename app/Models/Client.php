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
        'settlement_file_number',
        'settlement_legal_entity',
        'settlement_ats',
        'settlement_period',
        'settlement_work_code',
        'settlement_qm',
        'settlement_activity',
        'settlement_client_phone',
        'settlement_phone_number',
        'settlement_funder_name',
        'settlement_funder_address',
        'settlement_mailing_address',
        'settlement_declaration_signature',
        'settlement_card_number',
        'status',
        'notes',
        'follow_up_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'sort_order' => 'integer',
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

        static::deleted(function () {
            static::resequenceSortOrders();
        });

        static::restored(function (Client $client) {
            $max = static::query()->max('sort_order');
            $client->sort_order = $max === null ? 0 : (int) $max + 1;
            $client->saveQuietly();
        });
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

    /**
     * هل توجد بيانات تسوية غير رقم الملف؟ (لا نولّد رقماً لعميل بدون نية تسوية)
     *
     * @param  array<string, mixed>  $data
     */
    public static function hasSettlementPayloadBeyondNumber(array $data): bool
    {
        $keys = [
            'settlement_legal_entity',
            'settlement_ats',
            'settlement_period',
            'settlement_work_code',
            'settlement_qm',
            'settlement_activity',
            'settlement_client_phone',
            'settlement_phone_number',
            'settlement_funder_name',
            'settlement_funder_address',
            'settlement_mailing_address',
            'settlement_declaration_signature',
            'settlement_card_number',
        ];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * نظّف رقم التسوية الفارغ إلى null قبل الحفظ.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeSettlementFileNumberInput(array $data): array
    {
        if (! array_key_exists('settlement_file_number', $data)) {
            return $data;
        }

        $current = trim((string) ($data['settlement_file_number'] ?? ''));
        $data['settlement_file_number'] = $current !== '' ? $current : null;

        return $data;
    }

    /**
     * بعد حفظ العميل: خصّص الرقم تلقائياً عند الحاجة وزامن صف ملف التسوية.
     */
    public function finalizeSettlementNumbering(?int $createdBy = null): ?ClientFile
    {
        $number = trim((string) ($this->settlement_file_number ?? ''));

        if ($number === '') {
            $payload = $this->only([
                'settlement_legal_entity',
                'settlement_ats',
                'settlement_period',
                'settlement_work_code',
                'settlement_qm',
                'settlement_activity',
                'settlement_client_phone',
                'settlement_phone_number',
                'settlement_funder_name',
                'settlement_funder_address',
                'settlement_mailing_address',
                'settlement_declaration_signature',
                'settlement_card_number',
            ]);

            if (! static::hasSettlementPayloadBeyondNumber($payload)) {
                return null;
            }

            $existingFile = $this->clientFiles()->latest('id')->first();
            if ($existingFile) {
                // لا ننشئ ملفاً ثانياً عند التعديل — نربط رقم العميل بالملف الموجود
                $this->forceFill(['settlement_file_number' => $existingFile->file_number])->saveQuietly();

                return $existingFile;
            }

            $file = ClientFile::query()->create([
                'client_id' => $this->id,
                'branch_id' => $this->branch_id,
                // file_number فارغ → allocateNextFileNumber وفق إعداد النظام
                'legal_entity' => $this->settlement_legal_entity,
                'ats' => $this->settlement_ats,
                'period' => $this->settlement_period,
                'work_code' => $this->settlement_work_code,
                'qm' => $this->settlement_qm,
                'activity' => $this->settlement_activity,
                'client_phone' => $this->settlement_client_phone ?? $this->phone,
                'phone_number' => $this->settlement_phone_number,
                'funder_name' => $this->settlement_funder_name ?? $this->name,
                'funder_address' => $this->settlement_funder_address ?? $this->address,
                'mailing_address' => $this->settlement_mailing_address,
                'declaration_signature' => $this->settlement_declaration_signature,
                'card_number' => $this->settlement_card_number,
                'created_by' => $createdBy,
            ]);

            $this->forceFill(['settlement_file_number' => $file->file_number])->saveQuietly();

            return $file;
        }

        return $this->syncSettlementClientFile($createdBy);
    }

    /**
     * مزامنة صف ClientFile مع رقم التسوية على العميل حتى يدخل التسلسل الفعلي.
     */
    public function syncSettlementClientFile(?int $createdBy = null): ?ClientFile
    {
        $number = trim((string) ($this->settlement_file_number ?? ''));
        if ($number === '') {
            return null;
        }

        $existing = $this->clientFiles()
            ->withTrashed()
            ->where('file_number', $number)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $updates = [];
            if ($existing->branch_id === null && $this->branch_id !== null) {
                $updates['branch_id'] = $this->branch_id;
            }
            foreach ([
                'legal_entity' => 'settlement_legal_entity',
                'ats' => 'settlement_ats',
                'period' => 'settlement_period',
                'work_code' => 'settlement_work_code',
                'qm' => 'settlement_qm',
                'activity' => 'settlement_activity',
                'client_phone' => 'settlement_client_phone',
                'phone_number' => 'settlement_phone_number',
                'funder_name' => 'settlement_funder_name',
                'funder_address' => 'settlement_funder_address',
                'mailing_address' => 'settlement_mailing_address',
                'declaration_signature' => 'settlement_declaration_signature',
                'card_number' => 'settlement_card_number',
            ] as $fileAttr => $clientAttr) {
                $value = $this->{$clientAttr};
                if ($value !== null && trim((string) $value) !== '' && blank($existing->{$fileAttr})) {
                    $updates[$fileAttr] = $value;
                }
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing->fresh();
        }

        return ClientFile::query()->create([
            'client_id' => $this->id,
            'branch_id' => $this->branch_id,
            'file_number' => $number,
            'legal_entity' => $this->settlement_legal_entity,
            'ats' => $this->settlement_ats,
            'period' => $this->settlement_period,
            'work_code' => $this->settlement_work_code,
            'qm' => $this->settlement_qm,
            'activity' => $this->settlement_activity,
            'client_phone' => $this->settlement_client_phone ?? $this->phone,
            'phone_number' => $this->settlement_phone_number,
            'funder_name' => $this->settlement_funder_name ?? $this->name,
            'funder_address' => $this->settlement_funder_address ?? $this->address,
            'mailing_address' => $this->settlement_mailing_address,
            'declaration_signature' => $this->settlement_declaration_signature,
            'card_number' => $this->settlement_card_number,
            'created_by' => $createdBy,
        ]);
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
