<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasCustomFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    use BelongsToTenant, HasCustomFields, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'description',
        'government_entity',
        'city',
        'work_type',
        'unit_type',
        'unit_area',
        'site_address',
        'client_id',
        'branch_id',
        'status',
        'progress',
        'hide_progress_from_client',
        'start_date',
        'end_date',
        'budget',
        'consumed_budget_amount',
        'currency',
        'project_manager_id',
        'created_by',
        'renewal_reminder_date',
        'renewal_note',
        /** يُحدَّث من السيرفر فقط (تذكير التجديد) */
        'renewal_reminded_at',
        'custom_fields',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'renewal_reminder_date' => 'date:Y-m-d',
        'renewal_reminded_at' => 'datetime',
        'budget' => 'json',
        'consumed_budget_amount' => 'decimal:2',
        'progress' => 'integer',
        'hide_progress_from_client' => 'boolean',
        'custom_fields' => 'array',
        'stage_states' => 'array',
    ];

    /** الحقول الإضافية معلومات داخلية: لا تصل حساب العميل. */
    public function getHidden()
    {
        return auth()->user()?->isPortalClient() ? [...parent::getHidden(), 'custom_fields'] : parent::getHidden();
    }

    /** سجل الحالة هو ما يُظهر المشروع كما كان في لوحة التحكم بتاريخ سابق. */
    private function logStatusChange(?string $from): void
    {
        AuditLog::log(self::class, $this->id, 'status_changed', null, ['status' => $from], array_filter(['status' => $this->status,
            'cancel_reason' => $this->status === 'cancelled' ? request('cancel_reason') : null]));
    }

    protected static function booted(): void
    {
        // مشروع له حركة لا يُحذف من أي مسار
        static::deleting(function (Project $project) {
            if ($why = $project->deletionBlockers()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'لا يمكن حذف المشروع «'.$project->name.'» لأن له '.implode('، ', $why).'. غيّر حالته إلى «ملغي» بدلاً من حذفه.']);
            }
        });

        static::updated(function (Project $project) {
            if ($project->wasChanged('status')) {
                $project->logStatusChange($project->getOriginal('status'));
            }
        });

        static::saved(function (Project $project) {
            if ($project->wasRecentlyCreated || $project->wasChanged(['name', 'code', 'branch_id'])) {
                \App\Models\Finance\CostCenter::syncForProject($project);
            }
        });

        static::saving(function (Project $project) {
            if ($project->progress === null) {
                $project->progress = 0;
            } elseif ($project->progress > 100) {
                $project->progress = 100;
            } elseif ($project->progress < 0) {
                $project->progress = 0;
            }
        });

        static::creating(function (Project $project) {
            if ($project->branch_id === null && $project->client_id) {
                $project->branch_id = Client::branchIdForClient((int) $project->client_id);
            }
        });

        static::updating(function (Project $project) {
            if ($project->isDirty('client_id')) {
                $project->branch_id = Client::branchIdForClient(
                    $project->client_id !== null ? (int) $project->client_id : null
                );
            }
        });
    }

    /** ما يلزم تسويته قبل إلغاء المشروع؛ يظهر في تأكيد الإلغاء. */
    public function openCommitments(): ?string
    {
        $invoices = \App\Models\Finance\Invoice::withoutGlobalScope('tenant')->where('project_id', $this->id)
            ->whereNotIn('status', ['draft', 'cancelled', 'paid'])->count();
        $parts = array_filter([
            $invoices ? $invoices.' فاتورة غير محصلة' : null,
            $this->contracts()->withoutGlobalScope('tenant')->where('status', 'active')->exists() ? 'عقد نشط' : null,
        ]);

        return $parts ? 'تنبيه: على المشروع '.implode(' و', $parts).'، ولن تُلغى تلقائياً. سوِّها بعد الإلغاء.' : null;
    }

    /** @return list<string> */
    public function deletionBlockers(): array
    {
        $of = fn (string $model) => $model::query()->withoutGlobalScope('tenant')->where('project_id', $this->id)->exists();
        $center = \App\Models\Finance\CostCenter::idForProject($this->id);

        return array_keys(array_filter([
            'عقود' => $of(Contract::class),
            'مستخلصات' => $of(\App\Models\Finance\ProgressClaim::class),
            'فواتير' => $of(\App\Models\Finance\Invoice::class),
            'مصروفات' => $of(\App\Models\Finance\Expense::class),
            'صرف خامات' => $of(StockMovement::class),
            'قيود يومية' => $center && DB::table('journal_entry_lines')->where('cost_center_id', $center)->exists(),
        ]));
    }

    /** بيانات الموقع والوحدة المسجلة عند العميل، لملء المشروع منها. @return array<string, string> */
    public static function siteOf(?Client $client): array
    {
        return array_filter([
            'unit_type' => $client?->unit_type,
            'unit_area' => $client?->unit_area,
            'city' => $client?->unit_location,
            'site_address' => $client?->visit_location,
        ], fn ($v) => filled($v));
    }

    /**
     * كود ملف عمل جديد للسنة — PRJ-YYYY-####.
     * الافتراضي: تسلسل موحّد عبر كل الفروع.
     * عند تفعيل إعداد «إعادة الترقيم لكل فرع»: يبدأ من 0001 داخل الفرع.
     */
    public static function allocateNextCode(int $year, ?int $branchId): string
    {
        $prefix = (string) \App\Models\ModuleSetting::get('projects.project_prefix', 'PRJ-');
        $pattern = '/^'.preg_quote($prefix, '/').preg_quote((string) $year, '/').'-(\d+)$/';
        $perBranch = SystemSetting::resetFileNumberingPerBranch();

        $compute = static function () use ($year, $branchId, $pattern, $perBranch, $prefix): string {
            // Match by code prefix (not created_at year) so the sequence follows the setting
            // even if a row's created_at timezone/year differs from the code year.
            // بلا أي نطاق (شركة/حذف): قيد تفرّد الكود عام، فالعدّ لازم يرى كل الصفوف
            $query = static::query()
                ->withoutGlobalScopes()
                ->where('code', 'like', $prefix.$year.'-%');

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
            foreach ($query->pluck('code') as $code) {
                if (preg_match($pattern, (string) $code, $matches)) {
                    $max = max($max, (int) $matches[1]);
                }
            }

            return $prefix.$year.'-'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        };

        if (DB::transactionLevel() > 0) {
            return $compute();
        }

        return (string) DB::transaction($compute);
    }

    /** نطاق الرؤية: العميل ملفاته فقط، ومحدود النطاق ما يديره أو يشارك فيه. */
    public function scopeVisibleTo($query, User $user): void
    {
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0'); // no projects if no client record
            } else {
                $query->where('projects.client_id', $clientId);
            }
        } elseif ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('projects.project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q2) => $q2->where('user_id', $user->id));
            });
        }
    }

    /** مشاريع يجوز للمستخدم تحميلها تكلفة؛ $keep المختار سابقاً على المستند. */
    public function scopeCostPickable($query, User $user, ?int $keep = null): void
    {
        $allowed = \App\Support\FinanceBranch::limit(static::query()->visibleTo($user), \App\Support\FinanceBranch::lockedTo($user))->select('projects.id');

        // عبر استعلام فرعي: شرط مستخدم بلا قيود مجموعة فارغة، وorWhere بها تُهمل
        $query->where(fn ($q) => $q->whereIn('projects.id', $allowed)->orWhere('projects.id', $keep));
    }

    public static function costPickableRule(User $user, ?int $keep = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($user, $keep): void {
            if (! static::query()->costPickable($user, $keep)->whereKey((int) $value)->exists()) {
                $fail('المشروع المختار غير متاح.');
            }
        };
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function boqs(): HasMany
    {
        return $this->hasMany(ProjectBoq::class);
    }

    public const BOQ_CATEGORY_PREFIX = 'مقايسة: ';

    /** بنود مقايسة المشروع كأنواع مصروف: أحدث نسخة مجمدة، وإلا مقايسة العميل الحالية. */
    public function boqCategories(): array
    {
        $items = $this->boqs->sortByDesc('id')->first()?->items
            ?? $this->client?->boq?->items->toArray()
            ?? [];

        return array_values(array_unique(array_map(
            fn (array $i) => mb_substr(self::BOQ_CATEGORY_PREFIX.trim(($i['code'] ?? '').' '.($i['description'] ?? '')), 0, 255),
            $items,
        )));
    }

    /** يقبل فئة المقايسة فقط إذا كانت من بنود المشروع المختار. */
    public static function boqCategoryRule(mixed $projectId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($projectId): void {
            if (str_starts_with((string) $value, self::BOQ_CATEGORY_PREFIX)
                && ! in_array($value, self::find((int) $projectId)?->boqCategories() ?? [], true)) {
                $fail('بند المقايسة المختار لا يتبع هذا المشروع.');
            }
        };
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function teamMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function attachments(): HasMany
    {
        // ملفات مراحل التصميم لها تبويبها
        return $this->hasMany(ProjectAttachment::class)->whereNull('design_type');
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ProjectChatMessage::class);
    }

    /**
     * Get invoices for this project
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Invoice::class);
    }

    /**
     * Get expenses for this project
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Expense::class);
    }

    public function calculateProgressFromTasks(): int
    {
        $tasks = $this->tasks()
            ->where('status', '!=', 'cancelled')
            ->get(['status', 'progress']);

        return $this->aggregateProgressFromTaskCollection($tasks);
    }

    /**
     * Use when `tasks` are eager-loaded (e.g. projects index) to avoid one query per row.
     */
    public function progressFromLoadedTasks(): int
    {
        if (! $this->relationLoaded('tasks')) {
            return $this->calculateProgressFromTasks();
        }

        $tasks = $this->tasks->where('status', '!=', 'cancelled')->values();

        return $this->aggregateProgressFromTaskCollection($tasks);
    }

    private function aggregateProgressFromTaskCollection(Collection $tasks): int
    {
        if ($tasks->isEmpty()) {
            return (int) ($this->progress ?? 0);
        }

        $totalProgress = $tasks->sum(function (Task $task) {
            if ($task->progress !== null) {
                return (int) $task->progress;
            }

            return $this->mapStatusToProgress((string) $task->status);
        });

        $average = (int) round($totalProgress / max($tasks->count(), 1));

        return max(0, min(100, $average));
    }

    public function syncStatusFromTasks(): void
    {
        $totalTasks = $this->tasks()->where('status', '!=', 'cancelled')->count();
        $completedTasks = $this->tasks()->where('status', 'completed')->count();

        // الإقفال قرار تسليم يدوي: اكتمال المهام (أو عدم وجودها) لا يغيّر الحالة
        if ($completedTasks === $totalTasks) {
            return;
        }

        // If project is completed but has pending tasks, revert it to in_progress
        if ($this->status === 'completed') {
            $this->updateQuietly(['status' => 'in_progress']);
            $this->logStatusChange('completed');
        }
    }

    private function mapStatusToProgress(string $status): int
    {
        return match ($status) {
            'todo' => 0,
            'in_progress' => (int) \App\Models\ModuleSetting::get('projects.progress_in_progress', 50),
            'review' => (int) \App\Models\ModuleSetting::get('projects.progress_review', 75),
            'completed' => 100,
            default => 0,
        };
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'in_progress');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeByStatus($query, $status)
    {
        return $status === 'late' ? $query->late() : $query->where('projects.status', $status);
    }

    /** تجاوز تاريخ الانتهاء ولم يُغلق. */
    public function scopeLate($query)
    {
        return $query->whereNotIn('projects.status', ['completed', 'cancelled'])
            ->whereDate('projects.end_date', '<', now()->toDateString());
    }

    public function shouldHideProgressFromClient(): bool
    {
        return $this->hide_progress_from_client;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'planning' => 'قيد التخطيط',
            'in_progress' => 'قيد التنفيذ',
            'on_hold' => 'متوقف',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    /** ميزانية مشروع العقد هي قيمة العقد: لا تظهر لمن لا يرى العقود أو لا يرى الأرقام. */
    public function hidesBudgetFrom(?User $user): bool
    {
        if (! $user || ($user->can('work.contracts.view') && ! $user->isMoneyBlind())) {
            return false;
        }

        // shortcut: استعلام لكل مشروع ما لم يُحمَّل withExists('contracts')، أضِفه للقوائم الكبيرة
        return (bool) ($this->contracts_exists ?? $this->contracts()->exists());
    }

    public function toArray(): array
    {
        $data = parent::toArray();
        if ((isset($data['budget']) || isset($data['consumed_budget_amount'])) && $this->hidesBudgetFrom(auth()->user())) {
            $data['budget'] = $data['consumed_budget_amount'] = null;
        }

        return $data;
    }

    public function getBudgetFeesAttribute(): float
    {
        return (float) ($this->budget['fees'] ?? 0);
    }

    public function getBudgetHonorariumAttribute(): float
    {
        return (float) ($this->budget['honorarium'] ?? 0);
    }

    public function getBudgetTotalAttribute(): float
    {
        return (float) ($this->budget['total'] ?? 0);
    }

    /**
     * مدير الملف + أعضاء الفريق المربوطين بالمشروع — من يُسمح بتعيينهم للمهام والمهام الفرعية.
     *
     * @return Collection<int, User>
     */
    public function assignableUsersForTasks(): Collection
    {
        $this->loadMissing('projectManager:id,name,email', 'teamMembers:id,name,email');

        $users = collect();
        if ($this->project_manager_id && $this->projectManager) {
            $users->push($this->projectManager);
        }
        foreach ($this->teamMembers as $member) {
            if (! $users->contains('id', $member->id)) {
                $users->push($member);
            }
        }

        return $users->unique('id')->sortBy('name')->values();
    }

    /**
     * @return array<int, array{id: int, name: string, email: string}>
     */
    public function assignableUsersForTasksPayload(): array
    {
        return $this->assignableUsersForTasks()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
        ])->all();
    }

    /** @return list<int> */
    public function assignableUserIdsForTasks(): array
    {
        return $this->assignableUsersForTasks()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
