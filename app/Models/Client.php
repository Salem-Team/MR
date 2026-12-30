<?php

namespace App\Models;

use App\Contracts\StockAvailability;
use App\Imports\ClientsImport;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasCustomFields;
use App\Models\Finance\ChartOfAccount;
use App\Services\NotificationService;
use App\Services\ClientWorkflowService;
use App\Services\Inventory\ReservationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Client extends Model
{
    use BelongsToTenant, HasCustomFields, HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_PROSPECT = 'prospect';

    /** الاستيراد يضبطه مؤقتاً لإنشاء عملاء بلا رحلة. */
    public static bool $skipJourneyStart = false;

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
        'whatsapp',
        'facebook',
        'instagram',
        'tax_number',
        'status',
        'notes',
        'follow_up_at',
        'lead_status_id',
        'lead_sub_status_id',
        'source',
        'loss_reason',
        'priority',
        'assigned_to',
        'project_names',
        'unit_type',
        'unit_location',
        'visit_location',
        'unit_finishing',
        'unit_area',
        'custom_fields',
    ];

    /** حساب العميل لا تصله المعلومات الداخلية مع أي صفحة تُحمّل العميل كعلاقة. */
    public function getHidden()
    {
        return auth()->user()?->isPortalClient()
            ? [...parent::getHidden(), 'notes', 'priority', 'loss_reason', 'lead_sub_status_id', 'assigned_to', 'custom_fields']
            : parent::getHidden();
    }

    protected function casts(): array
    {
        return [
            'stage_overrides' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'is_qualified' => 'boolean',
            'qualified_at' => 'datetime',
            'sort_order' => 'integer',
            'project_names' => 'array',
            'custom_fields' => 'array',
        ];
    }

    /** المسؤول الذي اختاره منشئ العميل صراحةً؛ لا يغيّره التوزيع التلقائي. */
    public ?int $chosenAssignee = null;

    /** «العميل معاه إيه؟» من فورم الإضافة: [entry, cost_type]. */
    public array $journeyEntry = [null, null];

    protected static function booted(): void
    {
        // كل استعلام عن العملاء (قوائم، عدادات، تصدير، روابط مباشرة، API) يلتزم بما يراه المستخدم
        static::addGlobalScope('visibility', function (Builder $query) {
            if ($user = auth()->user()) {
                $query->visibleTo($user);
            }
        });

        static::creating(function (Client $client) {
            if ($client->sort_order === null || (int) $client->sort_order === 0) {
                $max = static::query()->withoutGlobalScope('visibility')->max('sort_order');
                $client->sort_order = $max === null ? 0 : (int) $max + 1;
            }
        });

        // المودريتور الأقل عملاً يعيّنه ClientWorkflowService::start بعد الإنشاء؛ هنا فقط البديل إن لم يوجد
        static::creating(function (Client $client) {
            // السيلز يرى عملاءه فقط، فما يضيفه بلا مسؤول يُسجَّل باسمه
            if (! $client->assigned_to && auth()->user()?->isSalesOnly()) {
                $client->assigned_to = auth()->id();
            }
            $client->chosenAssignee = $client->assigned_to ? (int) $client->assigned_to : null;
            // بلا رحلة (استيراد) لا يمر عبر start()، فنعيّن المودريتور الأقل عملاً هنا بنفس القاعدة
            $client->assigned_to ??= (static::$skipJourneyStart ? app(ClientWorkflowService::class)->assignee('data', $client)?->id : null)
                ?? CrmAutoAssignment::nextAssignee($client->tenant_id);
        });

        // عميل له حركة مالية لا يُحذف
        static::deleting(function (Client $client) {
            if (\App\Models\Finance\Payment::withoutGlobalScope('tenant')->where('client_id', $client->id)->exists()
                || \App\Models\Finance\Invoice::withoutGlobalScope('tenant')->where('client_id', $client->id)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'لا يمكن حذف العميل «'.$client->name.'» لأن له فواتير أو دفعات في الحسابات.']);
            }
        });

        // المحذوف لا يحجز مخزوناً؛ والمستعاد يحجز ما بقي متاحاً فقط.
        static::deleted(function (Client $client) {
            $client->materials()->withoutGlobalScopes()->get()
                ->each(fn (ClientMaterial $m) => app(ReservationService::class)->releaseMaterial($m));
        });
        static::restored(function (Client $client) {
            $r = app(ReservationService::class);
            foreach ($client->materials()->withoutGlobalScopes()->get() as $m) {
                $r->syncMaterial($m);
                if ($m->reserved_qty < ceil((float) $m->available_qty) - (int) $m->delivered_qty && app(StockAvailability::class)->availableQty($m->name, $m->unit, (int) $m->tenant_id, $m->warehouse_id) !== null) {
                    $r->hold($m, (int) $m->reserved_qty);
                }
            }
        });

        // كل عميل جديد (يدوي/API/موقع) يبدأ رحلته؛ الاستيراد يتجاوز بـ $skipJourneyStart
        static::created(function (Client $client) {
            if (! static::$skipJourneyStart && ! $client->isLost()) {
                try {
                    app(ClientWorkflowService::class)->start($client, $client->chosenAssignee, ...$client->journeyEntry);
                } catch (\Throwable $e) {
                    report($e); // فشل بدء الرحلة لا يُسقط إنشاء العميل
                }
            }
        });

        // تغيير المسؤول يدوياً (فردي/جماعي/تعديل) يُشعره؛ انتقال المراحل يحفظ بهدوء ويُشعر من ClientWorkflowService::sync
        // shortcut: إشعار لكل عميل (حتى 500 في الإسناد الجماعي)؛ اجمعها في إشعار واحد لو أزعجت الموظفين
        static::updated(function (Client $client) {
            if ($client->wasChanged('assigned_to') && $client->assigned_to) {
                $client->notifyAssigned((int) $client->assigned_to);
            }
        });

        // الانتقال إلى «خسارة» يقفل المرحلة المفتوحة ويسجل السبب مرة واحدة مع الموظف
        static::updated(function (Client $client) {
            if (! $client->wasChanged('lead_status_id') || ! $client->isLost()) {
                return;
            }
            $hadOpen = $client->assignments()->whereNull('completed_at')->exists();
            app(ClientWorkflowService::class)->closeOpen($client, auth()->user(), $client->loss_reason);
            if (! $hadOpen && filled($client->loss_reason)) {
                ClientActivity::log($client->id, auth()->id(), 'workflow_closed', 'سبب الخسارة: '.$client->loss_reason);
            }
        });

        // قواعد الانتقال هنا لتسري على كل مسار يغيّر المرحلة
        static::updating(function (Client $client) {
            if ($client->isDirty('lead_status_id') && $client->isLost() && ($why = $client->lossBlocker())) {
                $msg = 'لا يمكن تحويل العميل «'.$client->name.'» إلى خسارة لأن '.$why.'. حصّل أو ألغِ أولاً.';
                throw ValidationException::withMessages(['lead_status_id' => $msg, 'error' => $msg]);
            }
            if ($client->isDirty('lead_status_id') && blank($client->loss_reason)
                && LeadStatus::requiresLossReason((int) $client->lead_status_id ?: null)) {
                throw ValidationException::withMessages(['loss_reason' => 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة']);
            }
            if (! $client->isDirty('lead_status_id') || ! $client->getOriginal('lead_status_id')) {
                return;
            }
            $from = LeadStatus::withoutGlobalScopes()->whereKey($client->getOriginal('lead_status_id'))->value('key');
            if ($from === 'lost' && ! ModuleSetting::get('crm.allow_reopen_lost')) {
                throw ValidationException::withMessages(['lead_status_id' => 'لا يمكن إعادة فتح عميل مفقود (حسب إعدادات إدارة العملاء)']);
            }
            if ($from === 'done' && ! ModuleSetting::get('crm.allow_leave_done')) {
                throw ValidationException::withMessages(['lead_status_id' => 'لا يمكن نقل عميل بعد إتمام الصفقة (حسب إعدادات إدارة العملاء)']);
            }
        });

        // اسم دخول البوابة يتبع بريد العميل، أو هاتفه إن لم يكن له بريد
        static::updating(function (Client $client) {
            if ($client->isDirty(['email', 'phone']) && $user = $client->portalUser()) {
                $user->forceFill(['email' => $client->portalLogin($user), 'portal_client_id' => $client->id])->save();
            }
        });

        // الحالة الفرعية لا تبقى بعد الانتقال إلى مرحلة لا تتبعها
        static::saving(function (Client $client) {
            if ($client->lead_sub_status_id && $client->isDirty('lead_status_id')
                && ! LeadSubStatus::withoutGlobalScopes()->whereKey($client->lead_sub_status_id)->where('lead_status_id', $client->lead_status_id)->exists()) {
                $client->lead_sub_status_id = null;
            }
        });

        static::updated(function (Client $client) {
            if ($client->wasChanged('lead_status_id')) {
                AuditLog::log(self::class, $client->id, 'lead_status_changed', null,
                    ['lead_status_id' => $client->getOriginal('lead_status_id')],
                    ['lead_status_id' => $client->lead_status_id]);

                $from = $client->getOriginal('lead_status_id');
                $labels = LeadStatus::withoutGlobalScopes()->whereKey(array_filter([$from, $client->lead_status_id]))->pluck('name', 'id');
                ClientActivity::log($client->id, auth()->id(), 'lead_status_changed',
                    'تم تغيير المرحلة'.($from ? ' من '.($labels[$from] ?? '—') : '').' إلى '.($labels[$client->lead_status_id] ?? '—'),
                    oldValue: $labels[$from] ?? null, newValue: $labels[$client->lead_status_id] ?? null);
            }
        });

        // notes = آخر ملاحظة؛ سجلها في client_activities يُكتب هنا ليسري على كل مسار حفظ
        static::updating(function (Client $client) {
            if ($client->isDirty('notes')) {
                $client->keepUnloggedNote();
            }
        });

        static::created(function (Client $client) {
            if (filled($client->notes)) {
                $client->logNote($client->notes, $client->created_at);
            }
        });

        static::updated(function (Client $client) {
            if ($client->wasChanged('notes') && filled($client->notes)) {
                $client->logNote($client->notes);
            }
        });

        static::saved(function (Client $client) {
            if (($client->wasRecentlyCreated || $client->wasChanged('lead_status_id')) && $client->lead_status_id
                && LeadStatus::withoutGlobalScopes()->whereKey($client->lead_status_id)->value('key') === 'done') {
                $client->winDeal();
            }
        });

        static::deleted(function () {
            static::resequenceSortOrders();
        });

        static::restored(function (Client $client) {
            $max = static::query()->withoutGlobalScope('visibility')->max('sort_order');
            $client->sort_order = $max === null ? 0 : (int) $max + 1;
            $client->saveQuietly();
        });
    }

    private function isLost(): bool
    {
        return $this->lead_status_id && LeadStatus::withoutGlobalScopes()->whereKey($this->lead_status_id)->value('key') === 'lost';
    }

    /** ما يمنع إغلاق العميل بالخسارة: فاتورة غير محصلة أو عقد نشط أو مشروع قائم. */
    public function lossBlocker(): ?string
    {
        $unpaid = \App\Models\Finance\Invoice::withoutGlobalScope('tenant')->where('client_id', $this->id)
            ->whereNotIn('status', ['draft', 'cancelled', 'paid'])->get()
            ->contains(fn ($invoice) => $invoice->settlement()['amount_due'] > 0);

        return match (true) {
            $unpaid => 'عليه فواتير غير محصلة',
            Contract::withoutGlobalScope('tenant')->where('client_id', $this->id)->where('status', 'active')->exists() => 'له عقد نشط',
            Project::withoutGlobalScope('tenant')->where('client_id', $this->id)->whereNotIn('status', ['completed', 'cancelled'])->exists() => 'له مشروع قائم',
            default => null,
        };
    }

    /** إضافة ملاحظة تصبح هي الأحدث؛ تكرار نفس النص يُسجل مرة أخرى. */
    public function addNote(string $note): void
    {
        if ($note !== $this->notes) {
            $this->update(['notes' => $note]);

            return;
        }
        $this->keepUnloggedNote();
        $this->logNote($note);
    }

    /** ملاحظة قديمة بلا سجل تُحفظ فيه قبل استبدالها. */
    private function keepUnloggedNote(): void
    {
        $old = $this->getOriginal('notes');
        if (filled($old) && ! $this->activities()->where('action', 'note')->where('description', $old)->exists()) {
            $this->activities()->create(['action' => 'note', 'description' => $old, 'created_at' => $this->getOriginal('updated_at') ?? now()]);
        }
    }

    private function logNote(string $note, mixed $at = null): void
    {
        $this->activities()->create(['user_id' => auth()->id(), 'action' => 'note', 'description' => $note, 'created_at' => $at ?? now()]);
    }

    /** قواعد حقول الوحدة — مشتركة بين نموذجي الإنشاء/التعديل والاستيراد. */
    public static function unitRules(): array
    {
        return [
            'unit_type' => ['nullable', 'string', 'max:255'],
            'unit_location' => ['nullable', 'string', 'max:255'],
            'unit_finishing' => ['nullable', 'string', 'max:255'],
            'unit_area' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public const CONTACT_MESSAGES = [
        'whatsapp.regex' => 'رقم الواتساب غير صحيح',
        'facebook.url' => 'رابط فيسبوك غير صحيح',
        'facebook.regex' => 'أدخل رابط صفحة فيسبوك (facebook.com/...)',
        'instagram.url' => 'رابط إنستغرام غير صحيح',
        'instagram.regex' => 'أدخل رابط حساب إنستغرام (instagram.com/...)',
    ];

    /** قواعد حقول التواصل — مشتركة بين نموذجي الإنشاء/التعديل والاستيراد. */
    public static function contactRules(): array
    {
        return [
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
            'facebook' => ['nullable', 'url', 'max:255', 'regex:#^https?://([a-z0-9-]+\.)?(facebook\.com|fb\.com|fb\.me)/#i'],
            'instagram' => ['nullable', 'url', 'max:255', 'regex:#^https?://(www\.)?instagram\.com/#i'],
        ];
    }

    public function leadStatus(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class);
    }

    public function leadSubStatus(): BelongsTo
    {
        return $this->belongsTo(LeadSubStatus::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** موظفون إضافيون على العميل؛ المسؤول الأساسي يبقى assigned_to. */
    public function helpers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_helpers');
    }

    /** المساعدون بدون الأساسي (قد ينقله مسار العمل تلقائياً إلى أحدهم). */
    public function helperIds(): array
    {
        return $this->helpers->pluck('id')->reject(fn ($id) => (int) $id === (int) $this->assigned_to)->values()->all();
    }

    /**
     * $helperIds = null يعني بلا تغيير، إلا إزالة الأساسي الجديد (أو الكل إن صار بلا أساسي).
     * يعيد true إن تغيّرت القائمة.
     */
    public function syncHelpers(?array $helperIds, bool $primaryChanged): bool
    {
        if ($helperIds === null && ! $primaryChanged) {
            return false;
        }
        $helperIds ??= $this->helpers()->pluck('users.id')->all();
        $ids = $this->assigned_to ? array_diff(array_unique(array_map('intval', $helperIds)), [(int) $this->assigned_to]) : [];
        $changes = $this->helpers()->sync($ids);
        $this->unsetRelation('helpers');
        foreach ($changes['attached'] as $id) {
            $this->notifyAssigned((int) $id);
        }

        return $changes['attached'] !== [] || $changes['detached'] !== [];
    }

    private function notifyAssigned(int $userId): void
    {
        if ($userId !== (int) auth()->id() && $user = User::query()->withoutGlobalScope('tenant')->find($userId)) {
            if (! $this->isVisibleTo($user)) {
                return;
            }
            NotificationService::activity($user, 'عميل مسند إليك', 'تم إسناد العميل '.$this->name.' إليك', "/clients/{$this->id}");
        }
    }

    public function qualifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qualified_by');
    }

    /** «صفقة مكتملة»: تكسب أحدث صفقة مفتوحة، أو تنشئ صفقة فائزة إن لم توجد صفقة. */
    private function winDeal(): void
    {
        if ($open = $this->deals()->whereNotIn('stage', ['won', 'lost'])->latest('id')->first()) {
            $open->update(['stage' => 'won']);
        } elseif (! $this->deals()->where('stage', 'won')->exists()) {
            $this->deals()->create([
                'tenant_id' => $this->tenant_id,
                'title' => 'صفقة '.$this->name,
                'stage' => 'won',
                'currency' => (string) ModuleSetting::get('crm.default_currency', 'EGP'),
                'owner_id' => $this->assigned_to,
                'created_by' => auth()->id(),
            ]);
        }
    }

    /** التأهيل علامة مستقلة عن حالة المتابعة — لا تغيّر lead_status_id. */
    public function qualify(?int $userId = null): void
    {
        $userId ??= auth()->id();
        $this->forceFill(['is_qualified' => true, 'qualified_at' => now(), 'qualified_by' => $userId])->save();
        AuditLog::log(self::class, $this->id, 'qualified', $userId);
    }

    public function unqualify(?int $userId = null): void
    {
        $this->forceFill(['is_qualified' => false, 'qualified_at' => null, 'qualified_by' => null])->save();
        AuditLog::log(self::class, $this->id, 'unqualified', $userId ?? auth()->id());
    }

    /**
     * إعادة ترقيم العملاء غير المحذوفين: 0، 1، 2… حسب الترتيب الحالي ثم المعرف.
     */
    public static function resequenceSortOrders(): void
    {
        $ids = static::query()->withoutGlobalScope('visibility')->orderBy('sort_order')->orderBy('id')->pluck('id');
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

    public function boq(): HasOne
    {
        return $this->hasOne(ClientBoq::class);
    }

    public function journeyStages(): HasMany
    {
        return $this->hasMany(ClientJourneyStage::class);
    }

    public static function branchIdForClient(?int $clientId): ?int
    {
        if ($clientId === null) {
            return null;
        }

        $branchId = static::query()->withoutGlobalScope('visibility')->whereKey($clientId)->value('branch_id');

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

    /** صفوف مراحل رحلة العميل */
    public function assignments(): HasMany
    {
        return $this->hasMany(ClientAssignment::class);
    }

    /** المرحلة المفتوحة الحالية */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(ClientAssignment::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNull('completed_at'));
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ClientMaterial::class);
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

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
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
        // رقم محلي (0100...) لازم يلاقي المحفوظ بكود الدولة (+20100...)
        $phone = ctype_digit($search) ? (ltrim($search, '0') ?: $search) : $search;

        return $query->where(function ($q) use ($search, $phone) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$phone}%");
        });
    }

    /** حساب بوابة هذا العميل؛ الحسابات الأقدم من portal_client_id مربوطة بالبريد. */
    public function portalUser(): ?User
    {
        $email = mb_strtolower(trim((string) $this->getOriginal('email')));

        return User::query()->where('role', 'client')
            ->where(fn ($q) => $q->where('portal_client_id', $this->id)
                ->when($email !== '', fn ($q) => $q->orWhere(fn ($o) => $o->whereNull('portal_client_id')->whereRaw('LOWER(email) = ?', [$email]))))
            ->orderByDesc('portal_client_id')
            ->first();
    }

    /** اسم الدخول المستحق لهذا العميل، ويُرفض إن كان ناقصاً أو يخص حساباً آخر. */
    public function portalLogin(?User $current = null): string
    {
        $field = filled($this->email) ? 'email' : 'phone';
        $login = $field === 'email' ? User::normalizeLogin($this->email) : ClientsImport::phone($this->phone);
        if ($login === null) {
            throw ValidationException::withMessages(['phone' => 'اكتب رقم هاتف صحيح أو بريداً إلكترونياً لحساب دخول العميل']);
        }
        if (User::withTrashed()->where('email', $login)->when($current, fn ($q) => $q->whereKeyNot($current->id))->exists()) {
            throw ValidationException::withMessages([$field => $field === 'email'
                ? 'يوجد مستخدم مسجّل بهذا البريد — استخدم بريداً مختلفاً أو اربط حساباً موجوداً من إدارة المستخدمين.'
                : 'رقم الهاتف مستخدم في حساب دخول آخر — استخدم رقماً مختلفاً أو أضف بريداً إلكترونياً.']);
        }

        return $login;
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isPortalClient()) {
            if ($user->portal_client_id) {
                return $query->where('clients.id', $user->portal_client_id);
            }
            $email = mb_strtolower(trim((string) $user->email));

            return $email === '' ? $query->whereRaw('1 = 0') : $query->whereRaw('LOWER(clients.email) = ?', [$email]);
        }
        if (! $user->isSalesOnly()) {
            return $query;
        }

        // المبيعات: عملاؤه فقط؛ وبلا صلاحية صفحة العملاء يختفي بعد «الاتفاق على معاينة» حتى يتعاقد
        $query->where(fn ($o) => $o->where('clients.assigned_to', $user->id)
            ->orWhereHas('helpers', fn ($h) => $h->where('users.id', $user->id))
            ->orWhereHas('assignments', fn ($a) => $a->where('user_id', $user->id)));

        return $user->seesClientsPage() ? $query : $query->where(fn ($q) => $q
            ->whereNot(fn ($w) => self::wherePastSales($w, $user))
            ->orWhere(fn ($w) => self::whereSigned($w)));
    }

    public static function whereSigned(Builder $query): void
    {
        $query->whereHas('contracts', fn ($c) => $c->whereIn('status', Contract::SIGNED_STATUSES))
            ->orWhereHas('leadStatus', fn ($l) => $l->where('key', 'done'));
    }

    /** تجاوز الاتفاق على معاينة، وليس له مرحلة مفتوحة قبلها ولا مرحلة مفتوحة يمسكها هذا المستخدم. */
    public static function wherePastSales(Builder $query, User $user): void
    {
        $keys = array_keys(WorkflowStage::allFor($user->tenant_id));
        $early = array_slice($keys, 0, array_search('booking', $keys, true) + 1);

        $query->whereHas('assignments', fn ($a) => $a->whereNotIn('stage', $early))
            ->whereDoesntHave('assignments', fn ($a) => $a->whereNull('completed_at')
                ->where(fn ($w) => $w->whereIn('stage', $early)->orWhere('user_id', $user->id)));
    }

    public function isVisibleTo(User $user): bool
    {
        if (! $user->isPortalClient() && ! $user->isSalesOnly()) {
            return true;
        }

        return static::withTrashed()->withoutGlobalScope('visibility')->whereKey($this->id)->visibleTo($user)->exists();
    }

    /** المبيعات بعد الاتفاق على معاينة: عرض فقط بلا تعديل. */
    public function isReadOnlyFor(User $user): bool
    {
        return $user->isSalesOnly() && static::withTrashed()->withoutGlobalScope('visibility')->whereKey($this->id)
            ->where(fn ($q) => self::wherePastSales($q, $user))->exists();
    }

    /** «تم التعاقد»: عقد سارٍ أو مكتمل، أو مرحلة المتابعة «صفقة مكتملة». */
    public function isSigned(): bool
    {
        return $this->contracts()->whereIn('status', Contract::SIGNED_STATUSES)->exists() || $this->leadStatus?->key === 'done';
    }

    /**
     * عملاء له صلة عمل بالموظف عبر مشروع (مدير ملف، منشئ، أو عضو فريق).
     */
    public function scopeWhereAccessibleToEmployeeViaProjects(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('clients.assigned_to', $user->id)->orWhereHas('helpers', fn ($h) => $h->where('users.id', $user->id))->orWhereHas('assignments', fn ($a) => $a->where('user_id', $user->id))->orWhereHas('projects', function ($p) use ($user) {
            $p->where(function ($p2) use ($user) {
                $p2->where('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id)
                    ->orWhereHas('teamMembers', fn ($tm) => $tm->where('users.id', $user->id));
            });
        }));
    }

    public function isAccessibleToEmployeeViaProjects(User $user): bool
    {
        return (int) $this->assigned_to === (int) $user->id || $this->helpers()->whereKey($user->id)->exists() || $this->assignments()->where('user_id', $user->id)->exists() || $this->projects()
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
