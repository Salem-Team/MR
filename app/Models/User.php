<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Imports\ClientsImport;
use App\Services\Auth\LoginAsAdminService;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use App\Support\Platform\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasPushSubscriptions, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * أدوار المستخدمين الظاهرين في قائمة الموظفين (HR) وربط مسار {employee}.
     * يُستثنى منها العميل والشريك وغير الكادر الداخلي.
     */
    /** يشمل superadmin حتى تفتح روابط الإشعارات /hr/employees/{id} دون 404 */
    public const HR_EMPLOYEES_ROSTER_ROLES = ['superadmin', 'admin', 'manager', 'branch_manager', 'employee', 'staff', 'accountant', 'moderator', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office'];

    /** مراحل رحلة العميل بالترتيب (دور المسؤول عن كل مرحلة). */
    public const WORKFLOW_ROLES = ['moderator', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office', 'accountant'];

    public function extraWorkSites(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(WorkSite::class);
    }

    /** لوكيشن اليوم إن وُجد وحده، وإلا الأساسي + الإضافية؛ فارغة = يسجّل من أي مكان. */
    public function allowedWorkSiteIds(?string $date = null): array
    {
        $daily = DailyWorkSite::where('user_id', $this->id)->where('tenant_id', $this->tenant_id)
            ->whereDate('date', $date ?? today()->toDateString())->value('work_site_id');
        if ($daily) {
            return [$daily];
        }

        return array_values(array_filter([$this->work_site_id, ...$this->extraWorkSites()->pluck('work_sites.id')->all()]));
    }

    /** المقايسة بالصلاحية لا بالدور؛ التعديل يشمل العرض. */
    public function canBoq(string $action = 'view'): bool
    {
        return $this->hasPermission('clients.boq.edit') || ($action === 'view' && $this->hasPermission('clients.boq.view'));
    }

    /** إجراء على مرحلة من رحلة العميل بالصلاحية؛ المراحل المضافة (غير الأساسية) تبقى بدورها فلا قيد هنا. */
    public function canStage(string $key, string $action): bool
    {
        return ! isset(\App\Services\ClientWorkflowService::STAGES[$key]) || $this->hasPermission("clients.stage.$key.$action");
    }

    /** صلاحية المرحلة، أو إسنادها المفتوح لهذا العميل (عرض وتنفيذ وملاحظة فقط، بلا إعادة إسناد أو رجوع). */
    public function canStageFor(Client $client, string $key, string $action): bool
    {
        return $this->canStage($key, $action) || (in_array($action, ['view', 'act', 'note'], true)
            && $client->assignments()->whereNull('completed_at')->where('stage', $key)->heldBy($this)->exists());
    }

    /** من يمسك المرحلة الأساسية: يملك صلاحية تنفيذها عبر دور أو تجاوز (الأدمن بصلاحية الواجهة الكاملة لا يدخل التوزيع التلقائي). */
    public function scopeHoldingStagePermission($query, string $key)
    {
        return $query->holdingPermission("clients.stage.$key.act");
    }

    /** من مُنح الصلاحية صراحةً (دور أو تجاوز)، بلا الأدمن. */
    public function scopeHoldingPermission($query, string $slug)
    {
        $override = fn ($granted) => fn ($q) => $q->selectRaw('1')->from('user_permission_overrides as upo')->join('permissions as pp', 'pp.id', '=', 'upo.permission_id')
            ->whereColumn('upo.user_id', 'users.id')->where('pp.slug', $slug)->where('upo.granted', $granted);

        return $query->where(fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('user_role as ur')
            ->join('role_permission as rp', 'rp.role_id', '=', 'ur.role_id')->join('permissions as pm', 'pm.id', '=', 'rp.permission_id')
            ->whereColumn('ur.user_id', 'users.id')->where('pm.slug', $slug)->where('pm.is_active', true)->whereNull('pm.deleted_at'))
            ->orWhereExists($override(true)))->whereNotExists($override(false))
            // الأدمن يملك كل الصلاحيات لكن لا يدخل التوزيع التلقائي (كما كان بالدور)
            ->whereNotIn('users.role', ['superadmin', 'admin'])->whereDoesntHave('roles', fn ($r) => $r->whereIn('slug', ['superadmin', 'admin']));
    }

    /** دليل الحسابات الداخلي بالصلاحية. */
    public function canBoqGuide(): bool
    {
        return $this->hasPermission('clients.boq.guide');
    }

    /** إدارة أعمدة المقايسة/الدليل أو أقسام عرض 3D بالصلاحية (add|edit|delete). $scope: boq|boq_guide|offer3d */
    public function canManageColumns(string $scope, string $action): bool
    {
        return $this->hasPermission([
            'boq' => "clients.boq.columns.$action",
            'boq_guide' => "clients.boq.guide.columns.$action",
            'offer3d' => "finance.price_quotes.offer3d.sections.$action",
        ][$scope]);
    }

    /** تصميم عرض السعر 3D بالصلاحية. */
    public function canOffer3d(): bool
    {
        return $this->hasPermission('finance.price_quotes.offer3d');
    }

    /** عرض السعر بالصلاحية: من يملكها يراه ويمسك مراحله ولو كان دوره محجوباً مالياً. */
    public function seesOffer(): bool
    {
        return ! $this->isMoneyBlind() || $this->hasPermission('finance.price_quotes.view');
    }

    /** قيود تُمنح من صفحة الأدوار (صلاحية سلبية): تسري إن حملها أي دور للمستخدم، ولا تسري على الأدمن. */
    public function hasRestriction(string $slug): bool
    {
        // دور العمود users.role: قيده يسري حتى مع ربط آخر (كما كان قبل الصلاحيات)
        if (! in_array($this->role, ['superadmin', 'admin'], true) && Role::withoutGlobalScopes()->where('slug', $this->role)
            ->whereHas('permissions', fn ($q) => $q->where('slug', $slug))->exists()) {
            return true;
        }

        return $this->id !== null && ! $this->hasFullUiAccess() && in_array($slug, $this->getPermissionSlugs(), true);
    }

    /** لا يرى الأرقام المالية: من حمل قيد «إخفاء الأرقام». */
    public function isMoneyBlind(): bool
    {
        return $this->hasRestriction('finance.figures.hidden');
    }

    /** الدور من users.role أو من الأدوار المضافة (user_role). */
    /** يعلّم حاملي دور المبيعات ليقتصر عليهم اختيار «مسؤول المبيعات». */
    public static function flagSales(\Illuminate\Support\Collection $users): \Illuminate\Support\Collection
    {
        $sales = static::query()->holdingRole('sales')->pluck('id')->flip();

        return $users->each(fn (self $u) => $u->setAttribute('is_sales', $sales->has($u->id)));
    }

    public function scopeHoldingRole($query, string $slug)
    {
        return $query->where(fn ($q) => $q->where('users.role', $slug)->orWhereHas('roles', fn ($r) => $r->where('slug', $slug)));
    }

    /**
     * لا تُفترض لحسابات «واجهة كاملة» (أدمن/مالك…) — تُمنح فقط عبر pivot/تجاوز صريح (يحددها السوبر أدمن).
     *
     * @var list<string>
     */
    private const EXPLICIT_GRANT_PERMISSION_SLUGS = [
        'clients.copy_portal_credentials',
        'hr.employees.copy_credentials',
    ];

    /**
     * صلاحيات لا يُفترض منحها تلقائياً مع «واجهة كاملة» لغير السوبر أدمن — تُحسم من pivot فقط
     * (ومن قائمة الـ slugs المُرسلة للواجهة). يُطابق استثناء Gate::before عن الإقرار الشامل.
     */
    public static function permissionRequiresExplicitGrantForFullUiAccess(string $permissionSlug): bool
    {
        if (in_array($permissionSlug, self::EXPLICIT_GRANT_PERMISSION_SLUGS, true)) {
            return true;
        }

        return str_starts_with($permissionSlug, 'landing.trusted.')
            || str_starts_with($permissionSlug, 'landing.footer.');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'areas',
        'first_name',
        'last_name',
        'email',
        'password',
        'portal_password_recoverable',
        'must_change_password',
        'department_id',
        'branch_id',
        'default_cost_center_id',
        'work_site_id',
        'project_cost_basis',
        'pay_type',
        'designation_id',
        'employee_code',
        'phone',
        'date_of_birth',
        'gender',
        'marital_status',
        'experience_years',
        'joining_date',
        'termination_date',
        'employment_type',
        'payroll_mode',
        'payroll_schema_id',
        'payroll_custom_json',
        'status',
        'address',
        'city',
        'postal_code',
        'emergency_contact_name',
        'emergency_contact_phone',
        'profile_picture',
        'last_activity_at',
        'manager_id',
        'notify_project_chat',
        'notification_preferences',
        'social_insured',
        'social_insurance_number',
        'social_insurable_wage',
        'social_insurance_start_date',
        'medical_insured',
        'medical_card_number',
        'medical_plan_id',
        'medical_insurance_start_date',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'portal_password_recoverable',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        // الراتب لا يُرسل إلا بـ makeVisible بعد canSeeSalaryOf()
        'salary',
        'payroll_custom_json',
        'social_insurable_wage',
    ];

    /** @var list<string> */
    private const PRIVILEGED_MASS_ASSIGN_KEYS = ['role', 'permissions', 'salary', 'tenant_id', 'portal_client_id'];

    public static function generateEmployeeCode(): string
    {
        do {
            $code = 'EMP'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('employee_code', $code)->exists());

        return $code;
    }

    /**
     * Create user with privileged columns (not in $fillable). Use only from trusted server-side code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createTrusted(array $attributes): static
    {
        $privileged = [];
        $safe = [];
        foreach ($attributes as $key => $value) {
            if (in_array($key, self::PRIVILEGED_MASS_ASSIGN_KEYS, true)) {
                $privileged[$key] = $value;
            } else {
                $safe[$key] = $value;
            }
        }

        $model = new static($safe);
        // الدور يلزم قبل أول حفظ حتى لا يأخذ العميل كود موظف
        if (($privileged['role'] ?? null) === 'client') {
            $model->forceFill(['role' => 'client']);
        }
        $model->save();
        if ($privileged !== []) {
            $model->forceFill($privileged)->save();
        }

        return $model->fresh();
    }

    /** مناطق المعاينة المسؤول عنها الموظف؛ فاضية افتراضياً. */
    protected function areas(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::get(fn ($v) => $v === null ? [] : (is_array($v) ? $v : json_decode($v, true) ?? []));
    }

    /** MySQL تقارن الإيميل دون تفرقة بين الحروف وPostgreSQL تفرّق؛ التخزين الموحّد يحفظ الدخول والتفرّد. */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : mb_strtolower(trim($value));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            /** نص مشفّر في قاعدة البيانات — يُفك تلقائياً للعرض لمن يملك الصلاحية فقط في واجهة العميل */
            'portal_password_recoverable' => 'encrypted',
            'must_change_password' => 'boolean',
            'permissions' => 'array',
            'last_activity_at' => 'datetime',
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'termination_date' => 'date',
            'salary' => 'decimal:2',
            'payroll_custom_json' => 'array',
            'notification_preferences' => 'array',
            'areas' => 'array',
        ];
    }

    /** @var list<string>|null Slugs for this request (aligned with current RBAC cache version). */
    protected ?array $permissionSlugsRequestMemo = null;

    /** @var array<string, true>|null Map for O(1) hasPermission within the same request. */
    protected ?array $permissionSlugLookupMemo = null;

    /** @var array<string, true>|null Map for O(1) role checks within the same request. */
    protected ?array $roleSlugLookupMemo = null;

    /**
     * Memo: linked Client row for role=client (one query serves both resolveLinkedClientId and resolveLinkedClient).
     */
    private bool $linkedClientResolved = false;

    private ?Client $linkedClient = null;

    protected static function booted(): void
    {
        // الكود تلقائي لكل موظف ولا يأتي من المستخدم؛ العميل ليس موظفاً
        static::creating(function (User $user) {
            if (blank($user->employee_code) && $user->role !== 'client') {
                $user->employee_code = static::generateEmployeeCode();
            }
        });

        // مستخدم بلا tenant_id يُرفض عند اختياره مسؤولاً لعميل، فيرث مستأجر من أنشأه أو الافتراضي
        static::creating(function (User $user) {
            if (! empty($user->tenant_id) || ! Schema::hasColumn('users', 'tenant_id')) {
                return;
            }
            $user->tenant_id = auth()->user()?->tenant_id
                ?? Tenant::query()->where('slug', config('tenant.default_slug', 'default'))->value('id')
                ?? Tenant::query()->orderBy('id')->value('id');
        });

        static::updated(function (User $user) {
            // last_activity_at-only updates must not invalidate shared Inertia auth cache (multi-device stampede).
            $changed = array_keys($user->getChanges());
            $significant = array_values(array_diff($changed, ['last_activity_at', 'updated_at']));
            if ($significant === []) {
                return;
            }
            \App\Http\Controllers\UserProfileController::forgetProfileCache($user->id);
            \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($user->id);
        });
    }

    /**
     * سوبر أدمن: superadmin / super_admin / super-admin (عمود users.role أو slug في roles / user_role).
     * يُطبَّع بإزالة الشرطات والشرطات السفلية حتى يطابق الإنتاج الذي قد يخزّن super_admin بينما الكود القديم يتوقع superadmin فقط.
     */
    public static function normalizedRoleIndicatesSuperAdmin(?string $roleOrSlug): bool
    {
        $raw = strtolower(trim((string) ($roleOrSlug ?? '')));
        if ($raw === '') {
            return false;
        }
        // Match superadmin / super_admin / super-admin / "super admin" (production data entry variants).
        $compact = preg_replace('/[\s_\-]+/', '', $raw);

        return $compact === 'superadmin';
    }

    /**
     * بريد مُعرّف في config/auth.php (SUPERADMIN_EMAILS) — يُعامل كسوبر أدمن دائماً
     * حتى لو عمود role أو pivot غير متزامنين على السيرفر (مثلاً بعد استيراد DB أو خطأ RBAC).
     */
    public function isConfiguredSuperadminEmail(): bool
    {
        $email = strtolower(trim((string) ($this->email ?? '')));
        if ($email === '') {
            return false;
        }
        $list = config('auth.superadmin_emails', ['superadmin@admin.com']);
        if (! is_array($list) || $list === []) {
            return false;
        }

        return in_array($email, $list, true);
    }

    /**
     * البريد الأساسي للسيدر (superadmin@admin.com) — لا يُحذف من شاشة/API الموظفين؛ باقي حسابات السوبر أدمن يمكن حذفها بصلاحية الحذف.
     */
    public function isPrimaryProtectedSuperadminEmail(): bool
    {
        $email = strtolower(trim((string) ($this->email ?? '')));
        if ($email === '') {
            return false;
        }

        return $email === strtolower(LoginAsAdminService::ADMIN_EMAIL);
    }

    /** لا يبت أحد في طلبه بنفسه إلا المدير العام. */
    public function isBarredFromOwnRequest(int|string|null $ownerId): bool
    {
        return (int) $ownerId === (int) $this->id && ! $this->isSuperAdmin();
    }

    /**
     * Check if user is super admin.
     * يعتبر سوبر أدمن إذا: العمود role يطابق أحد أشكال superadmin، أو أي دور مرتبط بنفس التطبيع في user_role.
     */
    public function isSuperAdmin(): bool
    {
        if ($this->isConfiguredSuperadminEmail()) {
            return true;
        }

        if (self::normalizedRoleIndicatesSuperAdmin((string) ($this->role ?? ''))) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();
        foreach (array_keys($lookup) as $slug) {
            if (self::normalizedRoleIndicatesSuperAdmin((string) $slug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True if user is superadmin (any source) or has admin via role column or user_role pivot.
     * Replaces fragile in_array($user->role, ['superadmin', 'admin']).
     */
    /** حساب بوابة العميل: يرى سجله فقط. */
    public function isPortalClient(): bool
    {
        return ! $this->isSuperAdminOrAdmin() && $this->hasRole('client');
    }

    /** مبيعات بلا دور إداري: يختفي عنه العميل بعد الاتفاق على المعاينة حتى يتعاقد. */
    public function isSalesOnly(): bool
    {
        return ! $this->isPortalClient() && $this->hasRestriction('clients.own_only');
    }

    /** صفحة «العملاء» بصلاحيتها؛ صفحة «عميل محتمل» بصلاحية leads.view. */
    public function seesClientsPage(): bool
    {
        return $this->can('clients.view');
    }

    public function isSuperAdminOrAdmin(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (strtolower((string) ($this->role ?? '')) === 'admin') {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();

        return isset($lookup['admin']);
    }

    /**
     * واجهة كاملة (سايدبار، CASL، Gate، أزرار CRUD) — يتضمن admin/superadmin من العمود أو pivot،
     * و owner/superuser/root — دون «manager» حتى لا تُعرض كل الواجهة لمدير وحدة؛ الصلاحيات تحكم العرض.
     */
    public function hasFullUiAccess(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if ($this->isSuperAdminOrAdmin()) {
            return true;
        }

        $extraSlugs = ['owner', 'superuser', 'root'];
        $column = strtolower(preg_replace('/[\s_\-]+/', '', (string) ($this->role ?? '')));
        if (in_array($column, $extraSlugs, true)) {
            return true;
        }

        foreach (array_keys($this->getRoleSlugLookup()) as $slug) {
            $s = strtolower(preg_replace('/[\s_\-]+/', '', (string) $slug));
            if (in_array($s, $extraSlugs, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Scope tasks/projects to assignments (employee, staff, partner, branch_manager). False for superadmin/admin and similar.
     */
    public function hasRestrictedWorkDataScope(): bool
    {
        if ($this->isSuperAdminOrAdmin()) {
            return false;
        }
        $slugs = ['employee', 'staff', 'partner', 'branch_manager'];
        if (in_array($this->role, $slugs, true)) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();
        foreach ($slugs as $slug) {
            if (isset($lookup[$slug])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Roadmaps where at least one roadmap task is assigned to this user.
     *
     * @return list<int>
     */
    public function assignedRoadmapIds(): array
    {
        if (! Schema::hasTable('roadmap_tasks') || ! Schema::hasTable('roadmap_task_assignees')) {
            return [];
        }

        return RoadmapTask::query()
            ->whereHas('assignees', fn ($q) => $q->where('users.id', $this->id))
            ->distinct()
            ->pluck('roadmap_id')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Sidebar: unrestricted roles see roadmap; portal roles only if they have assigned roadmap tasks.
     */
    public function shouldShowRoadmapNavLink(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (! $this->hasRestrictedWorkDataScope()) {
            return true;
        }

        return count($this->assignedRoadmapIds()) > 0;
    }

    /**
     * Tickets list: employee, partner, branch_manager — نطاق طلبات/تعيينات ذاتية (يُكمّل مع TicketController + tickets.view_all).
     */
    public function hasRestrictedTicketListScope(): bool
    {
        if ($this->isSuperAdminOrAdmin()) {
            return false;
        }
        $slugs = ['employee', 'partner', 'branch_manager'];
        if (in_array($this->role, $slugs, true)) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();
        foreach ($slugs as $slug) {
            if (isset($lookup[$slug])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user is staff
     */
    public function isStaff(): bool
    {
        return in_array($this->role, ['staff', 'employee']);
    }

    /**
     * Check if user is client
     */
    public function isClient(): bool
    {
        return $this->role === 'client';
    }

    /**
     * مدير فرع — صلاحيات على عملاء وموظفي الفرع فقط (يُكمّلها branch_id على العميل والمستخدم).
     */
    public function isBranchManager(): bool
    {
        if (($this->role ?? '') === 'branch_manager') {
            return true;
        }

        return isset($this->getRoleSlugLookup()['branch_manager']);
    }

    /**
     * Whether list/detail queries for clients and HR employees should be limited to {@see $this->branch_id}.
     */
    public function shouldScopeQueriesToBranch(): bool
    {
        return $this->isBranchManager() && $this->branch_id !== null;
    }

    /**
     * موظف ومدير فرع: يريان في CRM عملاء مرتبطين بهما عبر ملفات العمل (مدير ملف / منشئ / عضو فريق) فقط.
     * يدعم أيضاً أدواراً مخصّصة من pivot عندما يكون دور الموظف هو الأساسي دون أدوار أعلى.
     */
    public function shouldLimitClientsToWorkAssignments(): bool
    {
        if ($this->isSuperAdminOrAdmin()) {
            return false;
        }

        if (in_array($this->role, ['employee', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office'], true)) {
            return true;
        }
        if (($this->role ?? '') === 'branch_manager') {
            return false;
        }

        $lookup = $this->getRoleSlugLookup();
        if (! isset($lookup['employee'])) {
            return false;
        }

        foreach (['superadmin', 'admin', 'manager', 'branch_manager', 'staff', 'accountant'] as $higher) {
            if (isset($lookup[$higher])) {
                return false;
            }
        }

        return true;
    }

    /**
     * أصول/عرض تشغيلي: الموظف ومدير الفرع يريان أصولاً معيّنة لهم فقط (assigned_to).
     */
    public function shouldLimitAssetsToAssignedOnly(): bool
    {
        if ($this->isSuperAdminOrAdmin()) {
            return false;
        }

        return in_array($this->role ?? '', ['employee', 'branch_manager'], true);
    }

    /**
     * المستخدمون الظاهرون في قائمة «الموظفين» (HR) — يُسمح بتعيينهم حاملاً للعهدة أو محاسباً مسؤولاً عن الموافقة.
     * يستثني العملاء والشركاء وأدوار النظام غير الموظف الداخلي.
     */
    /**
     * موظفون يمكن تعيينهم في عهدة: نفس منطق قائمة HR (كل غير العميل/الشريك) — يشمل الأدوار المخصّصة من إدارة الأدوار.
     */
    public function scopeForCustodyEmployeeRoster(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->whereHrEmployeesRoster();
    }

    /**
     * نفس نطاق قائمة الموظفين في HR (بدون شرط الحالة — الفلترة حسب الحالة في الاستعلام).
     */
    public function scopeWhereHrEmployeesRoster(Builder $query): Builder
    {
        // Treat any non-client/non-partner account as an internal HR employee row.
        // This supports custom roles (e.g. Arabic slugs like "عهد") created from roles management.
        return $query->where(function (Builder $q) {
            $q->whereNull('role')
                ->orWhereNotIn('role', ['client', 'partner']);
        });
    }

    /**
     * Check if user is partner
     */
    public function isPartner(): bool
    {
        return $this->role === 'partner';
    }

    /**
     * Broad "administrative" user: superadmin/admin via column or pivot, أو مدير فرع/وحدة/موظف كادر (column أو pivot).
     * HR middleware وlegacy props — لا يعني الواجهة الكاملة؛ انظر {@see hasFullUiAccess()}.
     */
    public function isAdmin(): bool
    {
        if ($this->isSuperAdminOrAdmin()) {
            return true;
        }
        if (in_array($this->role, ['manager', 'branch_manager', 'staff'], true)) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();

        return isset($lookup['manager']) || isset($lookup['branch_manager']) || isset($lookup['staff']);
    }

    /**
     * Remove oldest Sanctum tokens when sanctum.max_tokens_per_user is set (bounded multi-device; optional).
     * Transaction + lockForUpdate: two simultaneous logins cannot interleave read/delete and drop the wrong tokens.
     */
    public function pruneExcessPersonalAccessTokensIfConfigured(): void
    {
        $raw = config('sanctum.max_tokens_per_user');
        if ($raw === null || $raw === '' || (int) $raw < 1) {
            return;
        }
        $max = (int) $raw;

        DB::transaction(function () use ($max) {
            $keeperIds = $this->tokens()->orderByDesc('id')->limit($max)->lockForUpdate()->pluck('id');
            if ($keeperIds->isEmpty()) {
                return;
            }
            $prunedIds = $this->tokens()
                ->whereNotIn('id', $keeperIds)
                ->lockForUpdate()
                ->pluck('id');

            if ($prunedIds->isEmpty()) {
                return;
            }

            DB::table('user_sessions')->whereIn('personal_access_token_id', $prunedIds)->delete();
            $this->tokens()->whereIn('id', $prunedIds)->delete();
        }, 3);
    }

    /**
     * Update last activity without Eloquent events — avoids extra work and keeps multi-device logins off the hot User::updated path.
     */
    public function updateLastActivity(): void
    {
        if ((int) $this->id <= 0) {
            return;
        }
        $now = now();
        DB::table('users')->where('id', $this->id)->update([
            'last_activity_at' => $now,
            'updated_at' => $now,
        ]);
        $this->last_activity_at = $now;
    }

    /**
     * Check if user is online (active within last 5 minutes)
     */
    public function isOnline(): bool
    {
        if (! $this->last_activity_at) {
            return false;
        }

        return $this->last_activity_at->diffInMinutes(now()) <= 5;
    }

    /**
     * In-app (database) notification keys the user muted. Structure: notification_preferences.mute = string[].
     *
     * @return list<string>
     */
    public function mutedInAppNotificationKeys(): array
    {
        $p = $this->notification_preferences;
        if (! is_array($p)) {
            return [];
        }
        $mute = $p['mute'] ?? $p['mute_in_app'] ?? [];
        if (! is_array($mute)) {
            return [];
        }

        return array_values(array_filter($mute, fn ($x) => is_string($x) && $x !== ''));
    }

    /**
     * Whether an in-app notification with this meta should be stored. Checks meta keys: preference_key, event, category.
     */
    public function acceptsInAppNotification(?array $meta): bool
    {
        if ($meta === null || $meta === []) {
            return true;
        }
        $candidates = [];
        foreach (['preference_key', 'event', 'category'] as $k) {
            $v = $meta[$k] ?? null;
            if (is_string($v) && $v !== '') {
                $candidates[] = $v;
            }
        }
        if ($candidates === []) {
            return true;
        }
        $muted = $this->mutedInAppNotificationKeys();
        foreach ($candidates as $key) {
            if (in_array($key, $muted, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether UI may play in-app notification sounds (bell / real-time). Frontend mirrors this via notification_preferences.
     */
    public function inAppSoundsEnabled(): bool
    {
        $p = $this->notification_preferences;
        if (! is_array($p)) {
            return true;
        }
        if (array_key_exists('sound', $p) && $p['sound'] === false) {
            return false;
        }

        return ! in_array('in_app_sounds', $this->mutedInAppNotificationKeys(), true);
    }

    /**
     * الصفحة الرئيسية المناسبة للدور: بعد تسجيل الدخول، زر «الرئيسية»، واستبعاد لوحات لا تخص الدور.
     *
     * @return non-empty-string
     */
    public function defaultHomePath(): string
    {
        try {
            if ($this->isClient()) {
                return '/dashboard';
            }
            if ($this->isBranchManager()) {
                return '/dashboard';
            }
            // موظف البوابة الذاتية: حضور ذاتي (ليس لوحة HR الإدارية التي تتطلب hr.dashboard.view)
            if (($this->role ?? '') === 'employee' && ! $this->isSuperAdmin()) {
                return '/hr/attendance';
            }
            if (($this->role ?? '') === 'technical_office') {
                return '/technical-office/overview';
            }
        } catch (\Throwable) {
            // fall through
        }

        return '/dashboard';
    }

    /**
     * Get profile data for display
     */
    public function getProfileData(): array
    {
        $isSuper = $this->isSuperAdmin();
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'role' => $isSuper ? 'superadmin' : (string) ($this->role ?? ''),
            'is_superadmin' => $isSuper,
            'isSuperAdmin' => $isSuper,
            'full_ui_access' => $this->hasFullUiAccess(),
            'phone' => $this->phone,
            'profile_picture' => $this->profile_picture,
            'status' => $this->status,
            'is_online' => $this->isOnline(),
            'notify_project_chat' => (bool) ($this->notify_project_chat ?? true),
            'notification_preferences' => is_array($this->notification_preferences) ? $this->notification_preferences : [],
            'default_home_path' => $this->defaultHomePath(),
        ];

        if ($this->role === 'client') {
            $data['client_id'] = $this->resolveLinkedClientId();
        }

        return $data;
    }

    /** اسم الدخول المخزن في users.email: البريد، أو رقم الهاتف موحّداً لعميل بلا بريد. */
    public static function normalizeLogin(string $login): string
    {
        $login = strtolower(trim($login));

        return str_contains($login, '@') ? $login : (ClientsImport::phone($login) ?? $login);
    }

    private function resolveLinkedClientModel(): void
    {
        if ($this->linkedClientResolved) {
            return;
        }
        $this->linkedClientResolved = true;
        if ($this->role !== 'client') {
            $this->linkedClient = null;

            return;
        }
        if ($this->portal_client_id) {
            $this->linkedClient = Client::query()->find($this->portal_client_id);

            return;
        }
        $email = strtolower(trim((string) ($this->email ?? '')));
        if ($email === '') {
            $this->linkedClient = null;

            return;
        }
        $this->linkedClient = Client::query()->where('email', $email)->first();
        if ($this->linkedClient === null) {
            $this->linkedClient = Client::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        }
    }

    /**
     * CRM client id linked to this portal account (portal_client_id, or email for older accounts). Cached per request on this model instance.
     */
    public function resolveLinkedClientId(): ?int
    {
        $this->resolveLinkedClientModel();
        if ($this->linkedClient === null) {
            return null;
        }

        return (int) $this->linkedClient->getKey();
    }

    /**
     * Full Client model for portal users; same cache as {@see resolveLinkedClientId()}.
     */
    public function resolveLinkedClient(): ?Client
    {
        $this->resolveLinkedClientModel();

        return $this->linkedClient;
    }

    /**
     * Relationships
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * بدون نطاق tenant على Department: الـ FK يحدد الصف، وفرض tenant_id الحالي على الاستعلام
     * كان يخفي القسم إذا تعارض حلّ المستأجر للطلب مع departments.tenant_id للصف المشار إليه.
     */
    /** له مرؤوسون مباشرون. */
    public function hasTeam(): bool
    {
        return self::query()->where('manager_id', $this->id)->exists();
    }

    /** المدير المباشر: المرحلة الأولى في اعتماد الطلبات. */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScope('tenant');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class)->withoutGlobalScope('tenant');
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(UserSecurityEvent::class)->orderByDesc('created_at');
    }

    // HR Module Relationships
    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class, 'employee_shifts')
            ->withPivot('effective_from', 'effective_to', 'is_active')
            ->withTimestamps();
    }

    public function getCurrentShiftAttribute()
    {
        $today = now()->toDateString();

        return $this->shifts()
            ->wherePivot('is_active', true)
            ->wherePivot('effective_from', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('employee_shifts.effective_to')
                    ->orWhere('employee_shifts.effective_to', '>=', $today);
            })
            ->first();
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function attendanceRequests(): HasMany
    {
        return $this->hasMany(AttendanceRequest::class);
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(Salary::class);
    }

    public function appreciations(): HasMany
    {
        return $this->hasMany(Appreciation::class);
    }

    public function givenAppreciations(): HasMany
    {
        return $this->hasMany(Appreciation::class, 'awarded_by');
    }

    public function performances(): HasMany
    {
        return $this->hasMany(EmployeePerformance::class);
    }

    public function permissionRequests(): HasMany
    {
        return $this->hasMany(PermissionRequest::class);
    }

    public function shortLeaveRequests(): HasMany
    {
        return $this->hasMany(ShortLeaveRequest::class);
    }

    public function salaryAdvanceRequests(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRequest::class);
    }

    public function hrReviewedShortLeaves(): HasMany
    {
        return $this->hasMany(ShortLeaveRequest::class, 'hr_reviewed_by');
    }

    public function adminReviewedShortLeaves(): HasMany
    {
        return $this->hasMany(ShortLeaveRequest::class, 'admin_reviewed_by');
    }

    public function hrReviewedSalaryAdvances(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRequest::class, 'hr_reviewed_by');
    }

    public function adminReviewedSalaryAdvances(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRequest::class, 'admin_reviewed_by');
    }

    public function requestApprovals(): HasMany
    {
        return $this->hasMany(RequestApproval::class, 'approved_by');
    }

    /**
     * Get the branch this user belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function payrollSchema(): BelongsTo
    {
        return $this->belongsTo(PayrollSchema::class);
    }

    /**
     * Get custodies for this user (as employee)
     */
    public function custodies(): HasMany
    {
        return $this->hasMany(Custody::class, 'employee_id');
    }

    // Helper Methods
    public const WORKING_STATUSES = ['active', 'on_leave'];

    /**
     * Whether the user account is active (can log in and use the app).
     * Used by EnsureUserIsActive middleware.
     */
    public function isActive(): bool
    {
        return in_array($this->status ?? 'active', self::WORKING_STATUSES, true);
    }

    /** على رأس العمل أو في إجازة: يدخل النظام ويُحسب راتبه. */
    public function scopeWorking(Builder $query): Builder
    {
        return $query->whereIn('status', self::WORKING_STATUSES);
    }

    public function isActiveEmployee(): bool
    {
        return $this->status === 'active';
    }

    public function getAttendanceForDate($date)
    {
        return $this->attendances()->where('date', $date)->first();
    }

    public const MARITAL_STATUSES = ['single', 'married', 'divorced', 'widowed'];

    /** البيانات الشخصية الإلزامية للموظف والمتقدم للوظيفة. */
    public static function profileRules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:60'],
            'marital_status' => ['required', \Illuminate\Validation\Rule::in(self::MARITAL_STATUSES)],
            'gender' => ['required', 'in:male,female'],
        ];
    }

    /**
     * Get current shift for a specific date
     */
    public function currentShift($date = null)
    {
        $targetDate = $date ? (is_string($date) ? $date : $date->toDateString()) : now()->toDateString();

        return $this->shifts()
            ->wherePivot('is_active', true)
            ->wherePivot('effective_from', '<=', $targetDate)
            ->where(function ($q) use ($targetDate) {
                $q->whereNull('employee_shifts.effective_to')
                    ->orWhere('employee_shifts.effective_to', '>=', $targetDate);
            })
            ->orderByPivot('effective_from', 'desc')
            ->orderByDesc('employee_shifts.id')
            ->first();
    }

    /**
     * Get user's roles
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role')
            ->withPivot('assigned_at', 'assigned_by')
            ->withTimestamps();
    }

    /**
     * Enterprise: per-user permission overrides (grant or revoke specific permissions).
     */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }

    /**
     * Get permission slugs through roles (RBAC).
     * Use getPermissionSlugs() for a flat list; use $user->roles()->with('permissions') for full data.
     */
    public function getPermissionsThroughRoles(): \Illuminate\Support\Collection
    {
        return $this->roles()->with('permissions')->get()
            ->flatMap(fn ($role) => $role->permissions);
    }

    // public function activities()
    // {
    //     return $this->hasMany(UserActivity::class);
    // }

    /**
     * Permission Checking Methods
     */

    /**
     * Check if user has a specific role
     */
    public function hasRole(string $roleSlug): bool
    {
        // First check the simple role field for backward compatibility
        if ($this->role === $roleSlug) {
            return true;
        }

        // Superadmin has all roles
        if ($this->isSuperAdmin()) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();

        return isset($lookup[$roleSlug]);
    }

    /**
     * Check if user has any of the given roles
     */
    public function hasAnyRole(array $roleSlugs): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $lookup = $this->getRoleSlugLookup();
        foreach ($roleSlugs as $roleSlug) {
            if (isset($lookup[(string) $roleSlug])) {
                return true;
            }
        }

        return false;
    }

    /** بيانات راتب شخص: صاحبها، أو من يملك عرض كل الرواتب. */
    public function canSeeSalaryOf(?User $target = null): bool
    {
        return ($target && (int) $target->id === (int) $this->id)
            || $this->isSuperAdmin()
            || $this->hasPermission('hr.salaries.view_all');
    }

    /** كتابة الرواتب: لا تكفي رؤية المستخدم لراتبه، تلزم رؤية الكل مع التعديل. */
    /** باليومية أو بالساعة: users.salary سعر الوحدة، والراتب من الحضور. */
    public function isPaidByAttendance(): bool
    {
        return in_array($this->pay_type, ['daily', 'hourly'], true);
    }

    /** أساس تحميل الراتب على المشاريع: من يقبض باليومية أو بالساعة يتبع نظام قبضه. */
    public function projectCostBasis(): string
    {
        return match ($this->pay_type) {
            'daily' => 'days',
            'hourly' => 'hours',
            default => $this->project_cost_basis ?? 'hours',
        };
    }

    public function canEditSalaries(): bool
    {
        return $this->canSeeSalaryOf() && ($this->isSuperAdmin() || $this->hasPermission('hr.salaries.edit'));
    }

    public function hasPermission(string $permissionSlug): bool
    {
        if (Tenancy::deniesPermission($permissionSlug)) {
            return false;
        }

        if ($this->hasFullUiAccess() && ! $this->requiresExplicitGrantPermission($permissionSlug)) {
            return true;
        }

        if ($this->permissionSlugLookupMemo === null) {
            $this->permissionSlugLookupMemo = array_fill_keys($this->getPermissionSlugs(), true);
        }

        return isset($this->permissionSlugLookupMemo[$permissionSlug]);
    }

    private function requiresExplicitGrantPermission(string $permissionSlug): bool
    {
        return self::permissionRequiresExplicitGrantForFullUiAccess($permissionSlug);
    }

    /**
     * قائمة نماذج Permission النشطة لهذا المستخدم (للتدقيق / سجلات RBAC).
     * السوبر أدمن: كل الصلاحيات النشطة في الجدول؛ غيره: الصلاحيات المطابقة لـ getPermissionSlugs().
     *
     * @return Collection<int, Permission>
     */
    public function getAllPermissions(): Collection
    {
        if ($this->hasFullUiAccess()) {
            return Permission::query()
                ->where('is_active', true)
                ->orderBy('module')
                ->orderBy('slug')
                ->get();
        }

        $slugs = $this->getPermissionSlugs();
        if ($slugs === []) {
            return collect();
        }

        return Permission::query()
            ->whereIn('slug', $slugs)
            ->where('is_active', true)
            ->orderBy('module')
            ->orderBy('slug')
            ->get();
    }

    /**
     * صلاحيات إضافة/تعديل/حذف لوحدة (للمرور للفرونت كـ can).
     * السوبر أدمن يحصل دائماً على true, true, true.
     *
     * @param  array{create?: string, edit?: string, delete?: string}  $slugs  مفاتيح الصلاحيات، مثلاً ['create' => 'clients.create', 'edit' => 'clients.edit', 'delete' => 'clients.delete']
     * @return array{create: bool, edit: bool, delete: bool}
     */
    public function canCrud(array $slugs): array
    {
        $create = $slugs['create'] ?? 'create';
        $edit = $slugs['edit'] ?? 'edit';
        $delete = $slugs['delete'] ?? 'delete';

        return [
            'create' => $this->hasFullUiAccess() || $this->can($create),
            'edit' => $this->hasFullUiAccess() || $this->can($edit),
            'delete' => $this->hasFullUiAccess() || $this->can($delete),
        ];
    }

    /**
     * Check if user has any of the given permissions
     */
    public function hasAnyPermission(array $permissionSlugs): bool
    {
        foreach ($permissionSlugs as $slug) {
            if ($this->hasPermission((string) $slug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all permission slugs for the user (مع تخزين مؤقت لتسريع طلبات ما بعد تسجيل الدخول).
     * Merges: role permissions + table overrides (grant/revoke) + legacy JSON permissions.
     */
    public function getPermissionSlugs(): array
    {
        if ($this->permissionSlugsRequestMemo !== null) {
            return $this->permissionSlugsRequestMemo;
        }

        $cacheKey = RbacCacheService::userPermissionCacheKey($this->id);
        $ttl = (int) config('rbac.permission_slugs_ttl_seconds', 300);

        $this->permissionSlugsRequestMemo = Cache::remember($cacheKey, max(60, $ttl), function () {
            if ($this->hasFullUiAccess()) {
                $db = Permission::where('is_active', true)->pluck('slug')->toArray();
                $merged = array_values(array_unique(array_merge($db, PermissionRegistryService::allRegistrySlugs())));
                if (! $this->isSuperAdmin()) {
                    $merged = array_values(array_filter(
                        $merged,
                        static fn (mixed $slug) => ! self::permissionRequiresExplicitGrantForFullUiAccess((string) $slug)
                    ));
                }

                return $merged;
            }
            // Single query: user -> user_role -> role_permission -> permissions (distinct slugs)
            $rolePermissions = \Illuminate\Support\Facades\DB::table('user_role')
                ->join('role_permission', 'user_role.role_id', '=', 'role_permission.role_id')
                ->join('permissions', 'role_permission.permission_id', '=', 'permissions.id')
                ->where('user_role.user_id', $this->id)
                ->where('permissions.is_active', true)
                ->whereNull('permissions.deleted_at')
                ->distinct()
                ->pluck('permissions.slug')
                ->toArray();
            $all = array_unique($rolePermissions);

            // User permission overrides (grant/revoke) — single joined query (no model hydration).
            $overrides = \Illuminate\Support\Facades\DB::table('user_permission_overrides')
                ->join('permissions', 'user_permission_overrides.permission_id', '=', 'permissions.id')
                ->where('user_permission_overrides.user_id', $this->id)
                ->select(['permissions.slug', 'user_permission_overrides.granted'])
                ->get();
            foreach ($overrides as $override) {
                $slug = (string) ($override->slug ?? '');
                if ($slug === '') {
                    continue;
                }
                if ((bool) ($override->granted ?? false)) {
                    $all[] = $slug;
                } else {
                    $all = array_values(array_diff($all, [$slug]));
                }
            }
            $all = array_unique($all);

            // Legacy: JSON permissions (grant with slug, deny with !slug)
            $directPermissions = is_array($this->permissions) ? $this->permissions : [];
            $deniedPermissions = array_filter($directPermissions, fn ($p) => str_starts_with((string) $p, '!'));
            $deniedSlugs = array_map(fn ($p) => ltrim((string) $p, '!'), $deniedPermissions);
            $grantedPermissions = array_filter($directPermissions, fn ($p) => ! str_starts_with((string) $p, '!'));
            $all = array_unique(array_merge($all, $grantedPermissions));

            return array_values(array_diff($all, $deniedSlugs));
        });

        // After the cache, so switching a module off applies at once.
        if (Tenancy::current() !== null) {
            $this->permissionSlugsRequestMemo = array_values(array_filter(
                $this->permissionSlugsRequestMemo,
                static fn ($slug) => ! Tenancy::deniesPermission((string) $slug)
            ));
        }

        return $this->permissionSlugsRequestMemo;
    }

    /**
     * مسح كاش صلاحيات المستخدم (يُستدعى عند تغيير الأدوار أو الصلاحيات)
     */
    public function clearPermissionSlugsCache(): void
    {
        $this->permissionSlugsRequestMemo = null;
        $this->permissionSlugLookupMemo = null;
        $this->roleSlugLookupMemo = null;
        RbacCacheService::bumpVersion();
    }

    /**
     * Memoized role slug map for low-query permission/role checks.
     *
     * @return array<string, true>
     */
    private function getRoleSlugLookup(): array
    {
        if ($this->roleSlugLookupMemo !== null) {
            return $this->roleSlugLookupMemo;
        }

        $slugs = [];
        $add = static function (string $raw) use (&$slugs): void {
            $slug = strtolower(trim($raw));
            if ($slug === '') {
                return;
            }
            // توحيد الشرطة/الشرطة السفلية: دور «مدير فرع» مخزن بـ branch-manager بينما
            // كل فحوصات الكود تبحث عن branch_manager — بدون التطبيع لا يُفعَّل نطاق مدير الفرع إطلاقاً
            $slugs[$slug] = true;
            $slugs[str_replace('-', '_', $slug)] = true;
            $slugs[str_replace('_', '-', $slug)] = true;
        };

        if ($this->relationLoaded('roles')) {
            foreach ($this->roles as $role) {
                $add((string) ($role->slug ?? ''));
            }
        } else {
            foreach ($this->roles()->pluck('slug') as $dbSlug) {
                $add((string) $dbSlug);
            }
        }

        if ($this->role !== null && $this->role !== '') {
            $add((string) $this->role);
        }

        $this->roleSlugLookupMemo = $slugs;

        return $this->roleSlugLookupMemo;
    }

    /**
     * Role Management Methods
     */

    /**
     * Assign a role to the user
     */
    public function assignRole(int $roleId, ?int $assignedBy = null): void
    {
        if (! $this->roles()->where('roles.id', $roleId)->exists()) {
            $this->roles()->attach($roleId, [
                'assigned_at' => now(),
                'assigned_by' => $assignedBy ?? auth()->id(),
            ]);
            $this->clearPermissionSlugsCache();
            \App\Services\JobTitleSync::followRoles($this, [$roleId], []);
        }
    }

    /**
     * Remove a role from the user
     */
    public function removeRole(int $roleId): void
    {
        $removed = $this->roles()->detach($roleId);
        $this->clearPermissionSlugsCache();
        \App\Services\JobTitleSync::followRoles($this, [], $removed ? [$roleId] : []);
    }

    /**
     * Sync roles for the user
     */
    public function syncRoles(array $roleIds, ?int $assignedBy = null): void
    {
        $changes = $this->roles()->syncWithPivotValues($roleIds, [
            'assigned_at' => now(),
            'assigned_by' => $assignedBy ?? auth()->id(),
        ]);
        $this->clearPermissionSlugsCache();
        \App\Services\JobTitleSync::followRoles($this, $changes['attached'], $changes['detached']);
    }

    /**
     * Ensure a direct legacy permission slug is present on the user.
     * Used as a safety net when role matrices are temporarily out of sync.
     */
    public function ensureDirectPermission(string $permissionSlug): void
    {
        $permissionSlug = trim($permissionSlug);
        if ($permissionSlug === '') {
            return;
        }

        $direct = is_array($this->permissions) ? $this->permissions : [];
        $denied = '!'.$permissionSlug;
        $changed = false;

        if (in_array($denied, $direct, true)) {
            $direct = array_values(array_filter($direct, static fn ($item) => $item !== $denied));
            $changed = true;
        }

        if (! in_array($permissionSlug, $direct, true)) {
            $direct[] = $permissionSlug;
            $changed = true;
        }

        if (! $changed) {
            return;
        }

        $this->permissions = array_values(array_unique($direct));
        $this->save();
        $this->clearPermissionSlugsCache();
    }

    /**
     * Enterprise: sync per-user permission overrides. Each item: ['permission_id' => int, 'granted' => bool].
     * Dedupes by permission_id (last wins).
     */
    public function syncPermissionOverrides(array $overrides): void
    {
        $byPermission = [];
        foreach ($overrides as $item) {
            $permissionId = (int) ($item['permission_id'] ?? 0);
            $granted = (bool) ($item['granted'] ?? true);
            if ($permissionId <= 0) {
                continue;
            }
            $byPermission[$permissionId] = $granted;
        }
        $keepIds = [];
        foreach ($byPermission as $permissionId => $granted) {
            $record = $this->permissionOverrides()->firstOrNew(
                ['permission_id' => $permissionId],
                ['granted' => $granted]
            );
            $record->granted = $granted;
            $record->save();
            $keepIds[] = $record->id;
        }
        $hidden = Permission::query()->outsideSubscription()->pluck('id');
        $this->permissionOverrides()->whereNotIn('id', $keepIds)->whereNotIn('permission_id', $hidden)->delete();
        $this->clearPermissionSlugsCache();
    }
}
