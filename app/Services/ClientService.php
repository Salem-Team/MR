<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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

    /**
     * Data for client index: paginated list, stats (cached), filters.
     */
    public function getIndexData(Request $request): array
    {
        $query = Client::query()->with([
            'branch:id,name',
            'leadStatus:id,name,color',
            'assignee:id,name',
        ]);

        $user = $request->user();
        $branchSelectionLocked = (bool) ($user?->shouldScopeQueriesToBranch() ?? false);
        $this->applyClientIndexVisibility($query, $request);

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

        $sortField = $this->normalizeSortField($request->get('sort', 'sort_order'));
        $sortDirection = strtolower($request->get('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortField, $sortDirection)->orderBy('id', 'asc');

        $perPage = \App\Support\Pagination::perPage($request, 15);
        $clients = $query->paginate($perPage)->withQueryString();

        $clients->getCollection()->transform(function ($client) {
            try {
                $client->initials = $client->initials ?? '';
            } catch (\Throwable $e) {
                $client->initials = '';
            }

            return $client;
        });

        $filterBase = Client::query();
        $this->applyClientIndexVisibility($filterBase, $request);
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
            if ($request->filled('search')) {
                $kq->search($request->get('search'));
            }
            if ($request->boolean('qualified')) {
                $kq->where('is_qualified', true);
            }
            $kanbanClients = $kq->orderBy('sort_order')->limit(300)
                ->get(['id', 'name', 'company', 'phone', 'lead_status_id', 'is_qualified', 'source', 'assigned_to']);
        }

        return [
            'clients' => $clients,
            'stats' => $this->getIndexStats($request),
            'lead_statuses' => \App\Models\LeadStatus::ordered(
                \App\Models\LeadStatus::query()
                    ->withCount('clients')
                    ->with('subStatuses:id,lead_status_id,name')
            ),
            // shortcut: الكانبان يعرض أول 300 عميل في المراحل؛ ارفع الحد أو فلتر بالبحث عند تجاوزه.
            'kanban_clients' => $kanbanClients,
            'filters' => $request->only(['search', 'status', 'lead_status_id', 'qualified', 'view', 'branch_id', 'government_entity', 'sort', 'direction']),
            'governmentEntityFilterOptions' => $governmentEntityFilterOptions,
            'branches' => Branch::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
            'branch_selection_locked' => $branchSelectionLocked,
            'locked_branch_id' => $branchSelectionLocked ? $user?->branch_id : null,
            'sales_users' => \App\Models\User::query()->select('id', 'name')->orderBy('name')->limit(500)->get(),
            'activity_types' => \App\Models\CrmOption::names('activity_type'),
            'loss_reasons' => \App\Models\CrmOption::names('loss_reason'),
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

        return Cache::remember(self::INDEX_STATS_CACHE_KEY, self::INDEX_STATS_CACHE_TTL_SECONDS, function () {
            $lock = Cache::lock(self::INDEX_STATS_LOCK_KEY, self::INDEX_STATS_LOCK_SECONDS);
            if ($lock->get()) {
                try {
                    return $this->computeStats(Client::query(), 'global');
                } finally {
                    $lock->release();
                }
            }
            usleep(300000);

            return Cache::get(self::INDEX_STATS_CACHE_KEY) ?? $this->defaultStats();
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
        Cache::forget(self::INDEX_STATS_CACHE_KEY);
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
