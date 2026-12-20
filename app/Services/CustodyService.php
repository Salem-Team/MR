<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Custody;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Business logic for custody listing, stats, and form data.
 * Controllers remain thin: authorize → call service → render.
 */
class CustodyService
{
    private const INDEX_STATS_CACHE_KEY = 'custody_index_stats';

    private const INDEX_STATS_CACHE_TTL_SECONDS = 120;

    /**
     * Data for custody index: paginated list, stats, filter options, permissions.
     */
    public function getIndexData(Request $request, User $user): array
    {
        // بعد هجرة employee-only: لا أعمدة project_id/client_id ولا جدول custody_project — لا eager-load لعلاقات غير موجودة
        $with = [
            'employee',
            'branch',
            'accountantApprover',
            'adminApprover',
        ];
        if (Schema::hasColumn('custodies', 'assigned_approver_id')) {
            $with[] = 'assignedApprover';
        }
        if (Schema::hasColumn('custodies', 'invoice_id')) {
            $with[] = 'invoice';
        }
        $query = Custody::with($with);

        $this->applyIndexFilters($query, $request);
        $this->applyIndexScopeForUser($query, $user);

        $perPage = $this->normalizePerPage((int) $request->get('per_page', 15));
        $custodies = $query->latest()->paginate($perPage)->withQueryString();

        $filterOptions = $this->getFilterOptionsForIndex($user);

        return [
            'custodies' => $custodies,
            'stats' => $this->getIndexStats($user),
            'employees' => $filterOptions['employees'],
            'branches' => $filterOptions['branches'],
            'filters' => $request->only(array_filter([
                'status',
                'employee_id',
                'branch_id',
                Schema::hasColumn('custodies', 'project_id') ? 'project_id' : null,
                'search',
            ])),
        ];
    }

    /**
     * Form data for creating a custody: موظفون من قائمة HR فقط (نفس شاشة الموظفين).
     */
    public function getCreateFormData(?User $actor = null): array
    {
        $employeesQuery = User::forCustodyEmployeeRoster()
            ->select('id', 'name', 'email');
        if ($actor?->shouldScopeQueriesToBranch()) {
            $employeesQuery->where('branch_id', (int) $actor->branch_id);
        }
        $employees = $employeesQuery->orderBy('name')->get();

        // ملفات العملاء للربط بالعهدة
        $clientFiles = ClientFile::with('client:id,name,company')
            ->select('id', 'file_number', 'client_id', 'activity', 'funder_name')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'file_number' => $f->file_number,
                'client_id' => $f->client_id,
                'client_name' => $f->client?->name ?? $f->funder_name ?? '—',
                'client_company' => $f->client?->company ?? '',
                'activity' => $f->activity ?? '',
                'label' => ($f->file_number ?? '#'.$f->id).' — '.($f->client?->name ?? $f->funder_name ?? '—'),
            ]);

        return [
            'employees' => $employees,
            'clientFiles' => $clientFiles,
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'clients' => Client::select('id', 'name', 'company', 'phone')
                ->orderBy('name')
                ->get(),
        ];
    }

    /**
     * إحصائيات العهد. مع `$user`: يتوافق مع صلاحية المستخدم (قائمة العهد/لوحة التحكم).
     * بدون مستخدم (null): أرقام شاملة للمستأجر — للتقارير/وكلاء AI التي تفترض رؤية المؤسسة كاملة.
     */
    public function getIndexStats(?User $user = null): array
    {
        if ($user === null) {
            $ttl = self::INDEX_STATS_CACHE_TTL_SECONDS;
            $row = Cache::remember(self::INDEX_STATS_CACHE_KEY, $ttl, function () {
                return $this->statsRowForQuery(Custody::query());
            });

            return $this->formatStatsRow($row);
        }

        if ($user->shouldScopeQueriesToBranch()) {
            $scoped = Custody::query()->whereHas('employee', function (Builder $q) use ($user) {
                $q->where('branch_id', (int) $user->branch_id);
            });

            return $this->formatStatsRow($this->statsRowForQuery($scoped));
        }

        $fullAccess = $user->isSuperAdminOrAdmin() || $user->hasPermission('finance.custodies.approve');
        if ($fullAccess) {
            $ttl = self::INDEX_STATS_CACHE_TTL_SECONDS;
            $row = Cache::remember(self::INDEX_STATS_CACHE_KEY, $ttl, function () {
                return $this->statsRowForQuery(Custody::query());
            });

            return $this->formatStatsRow($row);
        }

        $scoped = Custody::query()->where(function (Builder $q) use ($user) {
            $q->where('custodies.employee_id', $user->id)
                ->orWhere('custodies.created_by', $user->id);
        });

        return $this->formatStatsRow($this->statsRowForQuery($scoped));
    }

    /**
     * @param  Builder<Custody>  $query
     */
    private function statsRowForQuery(Builder $query): ?object
    {
        return (clone $query)->selectRaw(
            'COUNT(*) as total, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_accountant, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_admin, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as closed, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as settled',
            [
                Custody::STATUS_PENDING_ACCOUNTANT_APPROVAL,
                Custody::STATUS_PENDING_ADMIN_APPROVAL,
                Custody::STATUS_APPROVED,
                Custody::STATUS_CLOSED,
                Custody::STATUS_SETTLED,
            ]
        )->first();
    }

    /**
     * @param  object|null  $row
     */
    private function formatStatsRow($row): array
    {
        return [
            'total' => (int) ($row->total ?? 0),
            'pending_accountant' => (int) ($row->pending_accountant ?? 0),
            'pending_admin' => (int) ($row->pending_admin ?? 0),
            'approved' => (int) ($row->approved ?? 0),
            'closed' => (int) ($row->closed ?? 0),
            'settled' => (int) ($row->settled ?? 0),
        ];
    }

    public static function forgetIndexStatsCache(): void
    {
        Cache::forget(self::INDEX_STATS_CACHE_KEY);
    }

    private function applyIndexFilters($query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }
        if ($request->filled('project_id') && Schema::hasColumn('custodies', 'project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }
    }

    private function applyIndexScopeForUser($query, User $user): void
    {
        if ($user->shouldScopeQueriesToBranch()) {
            $query->whereHas('employee', function (Builder $q) use ($user) {
                $q->where('branch_id', (int) $user->branch_id);
            });

            return;
        }

        if ($user->isSuperAdminOrAdmin() || $user->hasPermission('finance.custodies.approve')) {
            return;
        }
        $query->where(function (Builder $q) use ($user) {
            $q->where('custodies.employee_id', $user->id)
                ->orWhere('custodies.created_by', $user->id);
        });
    }

    private function getFilterOptionsForIndex(User $actor): array
    {
        $employeesQuery = User::forCustodyEmployeeRoster()->select('id', 'name');
        $branchesQuery = Branch::active()->select('id', 'name');
        if ($actor->shouldScopeQueriesToBranch()) {
            $employeesQuery->where('branch_id', (int) $actor->branch_id);
            $branchesQuery->whereKey((int) $actor->branch_id);
        }

        return [
            'employees' => $employeesQuery->orderBy('name')->get(),
            'branches' => $branchesQuery->orderBy('name')->get(),
        ];
    }

    private function normalizePerPage(int $perPage): int
    {
        $allowed = [10, 15, 25, 50];
        $max = (int) config('performance.max_per_page', 100);
        $perPage = max(1, min($perPage, $max));

        return in_array($perPage, $allowed, true) ? $perPage : 15;
    }
}
