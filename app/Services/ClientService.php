<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use App\Models\CrmOption;
use App\Models\ModuleSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Business logic for client listing and stats.
 * Keeps ClientController thin: authorize → call service → render.
 */
class ClientService
{
    private const INDEX_STATS_CACHE_KEY = 'clients_index_stats';

    private const INDEX_STATS_CACHE_TTL_SECONDS = 120;

    private const INDEX_STATS_LOCK_KEY = 'clients_index_stats_compute';

    private const INDEX_STATS_LOCK_SECONDS = 15;

    public const SEGMENTS = ['unassigned', 'overdue', 'no_action', 'no_contact', 'duplicates'];

    /**
     * Data for client index: paginated list, stats (cached), filters.
     */
    public function getIndexData(Request $request): array
    {
        $query = Client::query()->with([
            'branch:id,name',
            'leadStatus:id,key,name,color',
            'assignee:id,name',
            'helpers:users.id',
            'assignments:id,client_id,stage,completed_at,meta',
        ])->withExists(['contracts as has_signed_contract' => fn ($q) => $q->whereIn('status', \App\Models\Contract::SIGNED_STATUSES)]);

        $user = $request->user();
        $branchSelectionLocked = (bool) ($user?->shouldScopeQueriesToBranch() ?? false);
        $this->applyClientIndexVisibility($query, $request);
        $bucket = $request->query('potential');
        self::applyBucket($query, $bucket);

        if ($request->filled('search')) {
            $query->search($request->get('search'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }
        if ($request->filled('lead_status_id')) {
            $query->where('lead_status_id', (int) $request->get('lead_status_id'));
        }
        if ($request->boolean('qualified')) {
            $query->where('is_qualified', true);
        }
        if ($request->filled('government_entity')) {
            $ge = trim((string) $request->get('government_entity'));
            if ($ge !== '') {
                $query->where('company', 'like', '%'.$ge.'%');
            }
        }

        if ($request->filled('segment')) {
            self::applySegment($query, (string) $request->get('segment'));
        }
        self::applyPanelFilters($query, $request->query());

        $sortField = $this->normalizeSortField($request->get('sort', 'sort_order'));
        // الافتراضي: الأحدث أولًا؛ عند اختيار عمود بلا اتجاه يبقى تصاعديًا
        $sortDirection = strtolower($request->get('direction', $request->filled('sort') ? 'asc' : 'desc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortField, $sortDirection)->orderBy('id', $sortDirection);

        $allQuery = clone $query;
        $perPage = \App\Support\Pagination::perPage($request, 15);
        $clients = $query->paginate($perPage)->withQueryString();

        $clients->getCollection()->transform(function ($client) {
            try {
                $client->initials = $client->initials ?? '';
            } catch (\Throwable $e) {
                $client->initials = '';
            }

            $stage = ClientWorkflowService::currentStage($client->assignments);
            $client->setAttribute('workflow_stage_label', $stage === 'done' ? 'مكتمل' : ($stage ? \App\Models\WorkflowStage::forClient($client)[$stage]['name'] ?? null : null));
            $client->setAttribute('visit_at', $stage === 'visit'
                ? ($client->assignments->where('stage', 'booking')->sortBy('id')->last()?->meta['visit_at'] ?? null)
                : null);
            $client->unsetRelation('assignments');
            $client->setAttribute('signed', $client->has_signed_contract || $client->leadStatus?->key === 'done');
            $client->setAttribute('helper_ids', $client->helperIds());
            $client->unsetRelation('helpers');

            return $client;
        });

        $filterBase = Client::query();
        $this->applyClientIndexVisibility($filterBase, $request);
        self::applyBucket($filterBase, $bucket);
        $governmentEntityFilterOptions = $filterBase
            ->whereNotNull('company')
            ->where('company', '!=', '')
            ->distinct()
            ->orderBy('company')
            ->limit(400)
            ->pluck('company')
            ->values()
            ->all();

        $kanbanClients = [];
        if ($request->get('view') === 'kanban') {
            $kq = Client::query()->whereNotNull('lead_status_id');
            $this->applyClientIndexVisibility($kq, $request);
            self::applyBucket($kq, $bucket);
            if ($request->filled('search')) {
                $kq->search($request->get('search'));
            }
            if ($request->boolean('qualified')) {
                $kq->where('is_qualified', true);
            }
            $kanbanClients = $kq->orderBy('sort_order')->limit(300)
                ->get(['id', 'name', 'company', 'phone', 'lead_status_id', 'is_qualified', 'source', 'assigned_to'])
                ->load('helpers:users.id')
                ->each(fn (Client $client) => $client->setAttribute('helper_ids', $client->helperIds())->unsetRelation('helpers'));
        }

        return [
            'clients' => $clients,
            // لزر «تحديد الكل»: تُحمّل عند الطلب فقط، وبنفس حد الإجراءات الجماعية (500).
            'all_ids' => Inertia::lazy(fn () => $allQuery->limit(500)->pluck('id')),
            'stats' => $this->getIndexStats($request),
            'overview' => $this->getIndexOverview($request),
            'lead_statuses' => \App\Models\LeadStatus::ordered(
                \App\Models\LeadStatus::query()
                    ->withCount('clients')
                    ->with('subStatuses:id,lead_status_id,name')
            ),
            // shortcut: الكانبان يعرض أول 300 عميل في المراحل؛ ارفع الحد أو فلتر بالبحث عند تجاوزه.
            'kanban_clients' => $kanbanClients,
            'filters' => $request->only(['search', 'status', 'lead_status_id', 'qualified', 'view', 'branch_id', 'government_entity', 'segment', 'assigned_to', 'source', 'priority', 'created', 'area', 'stage', 'sort', 'direction', 'potential']),
            'governmentEntityFilterOptions' => $governmentEntityFilterOptions,
            'branches' => Branch::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
            'branch_selection_locked' => $branchSelectionLocked,
            'locked_branch_id' => $branchSelectionLocked ? $user?->branch_id : null,
            'sales_users' => \App\Models\User::flagSales(\App\Models\User::query()->select('id', 'name')->where('role', '!=', 'client')->orderBy('name')->limit(500)->get()),
            'activity_types' => \App\Models\CrmOption::names('activity_type'),
            'loss_reasons' => \App\Models\CrmOption::names('loss_reason'),
            'sources' => CrmOption::names('lead_source'),
            'priorities' => CrmOption::names('priority'),
            'unit_types' => CrmOption::names('unit_type'),
            'unit_finishings' => CrmOption::names('unit_finishing'),
        ];
    }

    /** مناطق القائمة مع مناطق مهندسي الموقع، حتى يطابق الاختيار إسناد المعاينة. */
    public function areaOptions(): array
    {
        $engineerAreas = \App\Models\User::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->holdingStagePermission('visit')
            ->where('status', 'active')
            ->get(['id', 'areas'])
            ->flatMap(fn ($u) => array_map('trim', $u->areas));

        return collect(CrmOption::names('area'))->merge($engineerAreas)->filter()->unique()->values()->all();
    }

    /**
     * '1' = صفحة «عميل محتمل»، 'all' = الجميع (روابط لوحة العملاء)، وغير ذلك = صفحة «العملاء» بلا المحتملين.
     * من لا يملك leads.view (المصمم والمهندس...) له صفحة «العملاء» فقط، فيرى فيها كل من تجاوز «الاتفاق على معاينة».
     * السيلز بلا صفحة العملاء يختفي عنه العميل من «المحتمل» بعد الاتفاق على معاينة، ويعود إليها بعد التعاقد.
     */
    public static function applyBucket(Builder $query, mixed $bucket): void
    {
        $user = auth()->user();
        $potential = fn (Builder $q) => self::wherePotential($q, $user?->tenant_id);

        if ((string) $bucket === '1') {
            if (! $user?->isSalesOnly() || $user->seesClientsPage()) {
                $query->where($potential);
            } else {
                $query->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where($potential)->whereNot(fn ($x) => Client::wherePastSales($x, $user)))
                    ->orWhere(fn ($w) => Client::whereSigned($w)));
            }

            return;
        }
        if ($user?->isPortalClient()) {
            return;
        }
        if ($user && ! $user->isSuperAdminOrAdmin() && ! $user->can('leads.view')) {
            $query->whereNot(fn ($q) => self::whereBeforeVisit($q, $user->tenant_id));
        } elseif ((string) $bucket !== 'all') {
            $query->whereNot($potential);
        }
    }

    /**
     * «محتمل» حتى يُنهي المرحلة التي اختارها الأدمن (crm.client_stage) أو يتعاقد. عملاء بلا رحلة (استيراد) عملاء فعليون.
     * صف المرحلة المُغلق بالخسارة أو الإرجاع لا يُعد إنهاءً لها.
     */
    private static function wherePotential(Builder $query, ?int $tenantId): void
    {
        $upTo = self::stagesUpTo($tenantId, (string) ModuleSetting::get('crm.client_stage'));

        $query->whereHas('assignments')
            ->whereDoesntHave('assignments', fn ($a) => $a->where(fn ($w) => $w
                ->whereNotIn('stage', $upTo)
                ->orWhere(fn ($d) => $d->where('stage', end($upTo))->whereNotNull('completed_at')
                    ->where(fn ($m) => $m->where('meta->returned', false)->orWhere('meta->finished', true)->orWhere('meta->sent_to_client', true)))))
            ->whereNot(fn ($q) => Client::whereSigned($q));
    }

    /** لم يتجاوز «الاتفاق على معاينة»: لا يفتحه من لا يملك leads.view. مستقل عن مرحلة التحول لعميل حتى لا يُحجب العميل عن فريق التنفيذ. */
    public static function whereBeforeVisit(Builder $query, ?int $tenantId): void
    {
        $query->whereHas('assignments')
            ->whereDoesntHave('assignments', fn ($a) => $a->whereNotIn('stage', self::stagesUpTo($tenantId, 'booking')));
    }

    /**
     * مراحل المستأجر بالترتيب حتى $stage. مرحلة غير موجودة عنده = «الاتفاق على معاينة».
     *
     * @return non-empty-array<int, string>
     */
    private static function stagesUpTo(?int $tenantId, string $stage): array
    {
        $keys = array_keys(\App\Models\WorkflowStage::allFor($tenantId));

        return array_slice($keys, 0, array_search(in_array($stage, $keys, true) ? $stage : 'booking', $keys, true) + 1);
    }

    /** نفس تعريف «محتمل» في applyBucket لعميل واحد، دون قيود المستخدم الحالي. */
    public static function isPotential(Client $client): bool
    {
        return Client::query()->withoutGlobalScopes()->whereKey($client->id)
            ->where(fn ($q) => self::wherePotential($q, $client->tenant_id))->exists();
    }

    /** فلاتر لوحة الفهرس (الفهرس والتصدير)؛ القيم غير المعروفة تُتجاهل. */
    public static function applyPanelFilters(Builder $query, array $params): void
    {
        $params = array_filter($params, 'is_scalar');

        if (ctype_digit((string) ($params['assigned_to'] ?? ''))) {
            $id = (int) $params['assigned_to'];
            $query->where(fn ($q) => $q->where('clients.assigned_to', $id)->orWhereHas('helpers', fn ($h) => $h->where('users.id', $id)));
        }

        foreach (['source' => 'lead_source', 'priority' => 'priority'] as $column => $type) {
            $value = (string) ($params[$column] ?? '');
            if ($value !== '' && CrmOption::query()->where('type', $type)->where('name', $value)->exists()) {
                $query->where('clients.'.$column, $value);
            }
        }

        if (($area = trim((string) ($params['area'] ?? ''))) !== '') {
            $query->where('clients.unit_location', $area);
        }

        $stage = (string) ($params['stage'] ?? '');
        if (isset(\App\Models\WorkflowStage::allFor(auth()->user()?->tenant_id)[$stage])) {
            $query->whereHas('assignments', fn ($q) => $q->whereNull('completed_at')->where('stage', $stage));
        } elseif ($stage === 'done') {
            $query->whereDoesntHave('assignments', fn ($q) => $q->whereNull('completed_at'))
                ->whereHas('assignments', fn ($q) => $q->where('meta->finished', true)
                    ->orWhere(fn ($q) => $q->where('stage', 'offer')->where('meta->sent_to_client', true)));
        }

        $range = match ($params['created'] ?? null) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'week' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            default => null,
        };
        if ($range) {
            $query->whereBetween('clients.created_at', $range);
        }
    }

    /** شرائح المتابعة؛ يستخدمها الفهرس والعدادات والتصدير. */
    public static function applySegment(Builder $query, string $segment): void
    {
        // العملاء المنتهون (مكتمل/خسارة) لا يحتاجون متابعة
        if (in_array($segment, ['overdue', 'no_action', 'no_contact'], true)) {
            $query->whereDoesntHave('leadStatus', fn ($q) => $q->withoutGlobalScopes()->whereIn('key', ['done', 'lost']));
        }

        match ($segment) {
            'unassigned' => $query->whereNull('clients.assigned_to'),
            'overdue' => $query->where('clients.follow_up_at', '<', now()),
            'no_action' => $query->whereNull('clients.follow_up_at'),
            'no_contact' => $query->where('clients.created_at', '<', now()->subDays(7))
                ->whereDoesntHave('activities', fn ($q) => $q
                    ->whereIn('action', CrmOption::query()->where('type', 'activity_type')->pluck('name'))
                    ->where('created_at', '>=', now()->subDays(7))),
            'duplicates' => $query->whereExists(fn ($q) => $q
                ->fromSub(DB::table('clients')->select('tenant_id', 'phone')
                    ->whereNull('deleted_at')->where('phone', '!=', '')
                    ->groupBy('tenant_id', 'phone')->havingRaw('COUNT(*) > 1'), 'dup')
                ->whereColumn('dup.phone', 'clients.phone')
                ->whereColumn('dup.tenant_id', 'clients.tenant_id')),
            default => null,
        };
    }

    /**
     * أعداد الشرائح والمراحل بنفس نطاق رؤية القائمة (بدون كاش).
     * اتجاه الشريحة = عملاؤها حسب شهر الإنشاء لآخر 6 أشهر.
     */
    private function getIndexOverview(Request $request): array
    {
        $scoped = function () use ($request): Builder {
            $query = Client::query();
            $this->applyClientIndexVisibility($query, $request);
            self::applyBucket($query, $request->query('potential'));

            return $query;
        };

        $columns = ['COUNT(*) as total'];
        $bindings = [];
        foreach (range(0, 5) as $i) {
            $from = now()->startOfMonth()->subMonths(5 - $i);
            $columns[] = "SUM(CASE WHEN clients.created_at >= ? AND clients.created_at < ? THEN 1 ELSE 0 END) as m{$i}";
            array_push($bindings, $from, $from->copy()->addMonth());
        }

        $segments = [];
        foreach (self::SEGMENTS as $segment) {
            $query = $scoped();
            self::applySegment($query, $segment);
            $row = $query->selectRaw(implode(', ', $columns), $bindings)->toBase()->first();
            $months = array_map(fn (int $i) => (int) $row->{"m{$i}"}, range(0, 5));
            [$previous, $current] = array_slice($months, -2);

            $segments[$segment] = [
                'count' => (int) $row->total,
                'months' => $months,
                'trend' => $previous ? (int) round(($current - $previous) / $previous * 100) : ($current ? 100 : 0),
            ];
        }

        $stages = $scoped()->selectRaw('lead_status_id, COUNT(*) as aggregate')
            ->groupBy('lead_status_id')->toBase()->pluck('aggregate', 'lead_status_id');

        return [
            'total' => (int) $stages->sum(),
            'stages' => $stages,
            'segments' => $segments,
        ];
    }

    /**
     * عملاء لقوائم منسدلة (مشروع، إلخ): نفس نطاق رؤية فهرس العملاء.
     * عند التعديل يمكن تمرير معرف عميل مرتبط بالسجل الحالي ليُدرَج حتى لو خرج عن الفلتر (بيانات قديمة).
     *
     * @return Collection<int, Client>
     */
    public function clientsForPicker(Request $request, ?int $alwaysIncludeClientId = null): Collection
    {
        $query = Client::query()->select(['id', 'name', 'company', 'email', 'sort_order']);
        $this->applyClientIndexVisibility($query, $request);
        $clients = $query->registryOrdered()->get();

        if ($alwaysIncludeClientId !== null && ! $clients->contains('id', $alwaysIncludeClientId)) {
            $extra = Client::query()
                ->select(['id', 'name', 'company', 'email', 'sort_order'])
                ->where('id', $alwaysIncludeClientId)
                ->first();
            if ($extra !== null) {
                $clients = $clients->push($extra)->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
            }
        }

        // رقم العميل (sort_order + 1) — يظهر في القوائم المنسدلة بنفس ترتيب سجل العملاء
        return $clients->each->append('client_number');
    }

    /**
     * نفس نطاق رؤية قائمة العملاء (فرع، تعيينات عمل، أو فرع من الطلب).
     */
    private function applyClientIndexVisibility(Builder $query, Request $request): void
    {
        $user = $request->user();
        if ($user && $user->shouldLimitClientsToWorkAssignments()) {
            $query->whereAccessibleToEmployeeViaProjects($user);
        } elseif ($user && $user->shouldScopeQueriesToBranch()) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->get('branch_id'));
        }
    }

    /**
     * Aggregated client stats. Cached with lock to avoid thundering herd (global totals only).
     * مدير فرع/موظف/فلتر فرع: إحصاءات حسب النطاق دون كاش عالمي.
     */
    public function getIndexStats(?Request $request = null): array
    {
        $user = $request?->user();

        // حساب البوابة لا يقرأ ولا يملأ الكاش العام
        if ($user?->isPortalClient()) {
            return $this->computeStats(Client::query(), 'portal');
        }

        if ($user && $user->shouldLimitClientsToWorkAssignments()) {
            return $this->computeStats(
                Client::query()->whereAccessibleToEmployeeViaProjects($user),
                'employee assignments'
            );
        }

        if ($user && $user->shouldScopeQueriesToBranch()) {
            return $this->computeStats(
                Client::query()->where('branch_id', $user->branch_id),
                'branch'
            );
        }

        if ($request?->filled('branch_id')) {
            return $this->computeStats(
                Client::query()->where('branch_id', (int) $request->get('branch_id')),
                'branch filter'
            );
        }

        return Cache::remember(self::statsCacheKey(), self::INDEX_STATS_CACHE_TTL_SECONDS, function () {
            $lock = Cache::lock(self::INDEX_STATS_LOCK_KEY, self::INDEX_STATS_LOCK_SECONDS);
            if ($lock->get()) {
                try {
                    return $this->computeStats(Client::query(), 'global');
                } finally {
                    $lock->release();
                }
            }
            usleep(300000);

            return Cache::get(self::statsCacheKey()) ?? $this->defaultStats();
        });
    }

    /**
     * تجميع إحصاءات الحالة في استعلام واحد على أي نطاق رؤية.
     */
    private function computeStats(Builder $query, string $scopeLabel): array
    {
        try {
            $row = $query->selectRaw(
                'COUNT(*) as total_clients, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active_clients, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as inactive_clients, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as prospect_clients',
                [Client::STATUS_ACTIVE, Client::STATUS_INACTIVE, Client::STATUS_PROSPECT]
            )->first();

            return [
                'total_clients' => (int) ($row->total_clients ?? 0),
                'active_clients' => (int) ($row->active_clients ?? 0),
                'inactive_clients' => (int) ($row->inactive_clients ?? 0),
                'prospect_clients' => (int) ($row->prospect_clients ?? 0),
            ];
        } catch (\Throwable $e) {
            Log::channel('single')->warning("ClientService::getIndexStats ({$scopeLabel}) failed", ['message' => $e->getMessage()]);

            return $this->defaultStats();
        }
    }

    private function defaultStats(): array
    {
        return [
            'total_clients' => 0,
            'active_clients' => 0,
            'inactive_clients' => 0,
            'prospect_clients' => 0,
        ];
    }

    public static function forgetIndexStatsCache(): void
    {
        Cache::forget(self::statsCacheKey());
    }

    private static function statsCacheKey(): string
    {
        return self::INDEX_STATS_CACHE_KEY.':'.auth()->user()?->tenant_id;
    }

    /**
     * Whitelist sort columns to avoid SQL injection.
     */
    private function normalizeSortField(string $field): string
    {
        $allowed = ['sort_order', 'created_at', 'updated_at', 'name', 'company', 'email', 'status', 'id'];

        return in_array($field, $allowed, true) ? $field : 'sort_order';
    }
}
