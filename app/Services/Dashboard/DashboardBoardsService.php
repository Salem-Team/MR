<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ClientService;
use App\Support\DashboardWorkScopeQueries;
use App\Support\FinanceBranch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** كروت ورسوم وجداول لوحة التحكم (عرض فقط). كل قسم null لمن لا يملك صلاحيته، وفشل قسم لا يُسقط اللوحة. */
final class DashboardBoardsService
{
    private const ROWS = 6;

    private const OPEN_INVOICES = ['sent', 'partially_paid', 'overdue'];

    private const PROJECT_STATUSES = [
        'planning' => 'قيد التخطيط', 'in_progress' => 'قيد التنفيذ', 'on_hold' => 'متوقف', 'completed' => 'مكتمل', 'cancelled' => 'ملغي',
    ];

    /** @return array{clients: ?array<string, mixed>, projects: ?array<string, mixed>, tasks: ?array<string, mixed>, finance: ?array<string, mixed>, stock: ?array<string, mixed>} */
    public function build(User $user, ?int $clientId, bool $clients, bool $projects, bool $tasks, bool $finance): array
    {
        return [
            'clients' => $clients && $user->role !== 'client' ? rescue(fn () => $this->clients($user)) : null,
            'projects' => $projects ? rescue(fn () => $this->projects($user, $clientId)) : null,
            'tasks' => $tasks ? rescue(fn () => $this->tasks($user, $clientId)) : null,
            'finance' => $finance ? rescue(fn () => $this->finance($user, $clientId)) : null,
            'stock' => $user->role !== 'client' && $user->hasPermission('warehouses.main.view') ? rescue(fn () => $this->stock()) : null,
        ];
    }

    /**
     * اللوحة كما كانت في نهاية يوم سابق، من سجلات التغيير والحركات.
     *
     * @return array<string, mixed>
     */
    public function buildAsOf(User $user, ?int $clientId, bool $clients, bool $projects, bool $tasks, bool $contracts, bool $finance, Carbon $day): array
    {
        return [
            'clients' => $clients && $user->role !== 'client' ? rescue(fn () => $this->clients($user, $day)) : null,
            'projects' => $projects ? rescue(fn () => $this->projectsAsOf($user, $clientId, $day)) : null,
            'tasks' => $tasks ? rescue(fn () => $this->tasksAsOf($user, $clientId, $day)) : null,
            'contracts' => $contracts ? rescue(fn () => $this->contractsAsOf($user, $clientId, $day)) : null,
            'finance' => $finance ? rescue(fn () => $this->finance($user, $clientId, $day)) : null,
            'stock' => $user->role !== 'client' && $user->hasPermission('warehouses.main.view') ? rescue(fn () => $this->stockAsOf($day)) : null,
        ];
    }

    private function clients(User $user, ?Carbon $day = null): array
    {
        // visibleTo صراحةً: النطاق العام يعتمد على auth() وهو فارغ داخل مهام التسخين
        $query = fn () => Client::query()->withoutGlobalScope('visibility')->visibleTo($user)
            ->when($user->shouldLimitClientsToWorkAssignments(), fn ($q) => $q->whereAccessibleToEmployeeViaProjects($user))
            ->when(! $user->shouldLimitClientsToWorkAssignments() && $user->shouldScopeQueriesToBranch(), fn ($q) => $q->where('clients.branch_id', $user->branch_id))
            ->when($day, fn ($q) => $q->where('clients.created_at', '<=', $day));

        $stages = $day ? $this->stagesAsOf($query()->toBase()->pluck('clients.lead_status_id', 'clients.id'), $day) : null;
        $perStatus = $stages
            ? $stages->countBy(fn ($stage) => (string) $stage)
            : $query()->toBase()->selectRaw('clients.lead_status_id as id, COUNT(*) as cnt')->groupBy('clients.lead_status_id')->pluck('cnt', 'id');
        $pipeline = LeadStatus::ordered()->filter(fn (LeadStatus $s) => $s->is_active || isset($perStatus[$s->id]))
            ->map(fn (LeadStatus $s) => ['name' => $s->label, 'color' => $s->color, 'count' => (int) ($perStatus[$s->id] ?? 0)])->values();
        $total = (int) $perStatus->sum();
        if (($none = $total - $pipeline->sum('count')) > 0) {
            $pipeline->push(['name' => 'بدون حالة', 'color' => null, 'count' => $none]);
        }

        if ($day) {
            $late = $this->lateFollowUpsAsOf($query()->toBase()->pluck('clients.follow_up_at', 'clients.id'), $stages, $day);
        } else {
            $overdue = $query();
            ClientService::applySegment($overdue, 'overdue');
            $late = $overdue->count();
        }

        return [
            'total' => $total,
            'new_month' => $query()->where('clients.created_at', '>=', ($day ?? now())->copy()->startOfMonth())->count(),
            'late_follow_ups' => $late,
            'pipeline' => $pipeline->all(),
        ];
    }

    /** المرحلة في نهاية اليوم = القيمة القديمة في أول تغيير حدث بعده. */
    private function stagesAsOf(Collection $stages, Carbon $day): Collection
    {
        // shortcut: كل تغييرات المراحل بعد اليوم في الذاكرة؛ يُجمَّع في SQL إذا صارت بعشرات الآلاف
        AuditLog::query()->where('model_type', Client::class)->where('action', 'lead_status_changed')->where('created_at', '>', $day)
            ->whereIn('model_id', Client::query()->withoutGlobalScope('visibility')->select('id'))
            ->orderByDesc('id')->get(['id', 'model_id', 'old_values'])
            ->each(fn (AuditLog $log) => $stages->has($log->model_id) && $stages->put($log->model_id, $log->old_values['lead_status_id'] ?? null));

        return $stages;
    }

    /** الموعد الساري يومها = آخر موعد سُجّل حتى ذلك اليوم، والموعد الحالي لمن لم يتغير موعده بعده. */
    private function lateFollowUpsAsOf(Collection $followUps, Collection $stages, Carbon $day): int
    {
        // shortcut: سجل المواعيد كله في الذاكرة؛ يُجمَّع في SQL إذا صار بعشرات الآلاف
        $logs = ClientActivity::query()->where('action', 'follow_up_changed')
            ->whereIn('client_id', Client::query()->withoutGlobalScope('visibility')->select('id'))
            ->orderBy('id')->get(['client_id', 'description', 'created_at'])->groupBy('client_id');
        $closed = LeadStatus::ordered()->whereIn('key', ['done', 'lost'])->pluck('id');

        return $followUps->filter(function ($current, $id) use ($logs, $stages, $closed, $day) {
            [$before, $after] = ($logs[$id] ?? collect())->partition(fn ($log) => $log->created_at->lte($day));
            if ($after->isNotEmpty()) {
                $current = preg_match('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', (string) $before->last()?->description, $m) ? $m[0] : null;
            }

            return $current && Carbon::parse($current)->lt($day) && ! $closed->contains($stages[$id] ?? null);
        })->count();
    }

    private function projects(User $user, ?int $clientId): array
    {
        $query = fn () => DashboardWorkScopeQueries::projectsQuery($user, $clientId);
        $counts = $query()->toBase()->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');

        return [
            'total' => (int) $counts->sum(),
            'active' => (int) ($counts['in_progress'] ?? 0),
            'late' => $query()->late()->count(),
            'by_status' => collect(self::PROJECT_STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])
                ->where('count', '>', 0)->values()->all(),
            // الأقرب تسليماً أولاً، وما بلا تاريخ في الآخر
            'rows' => $query()->where('status', 'in_progress')->with(['client' => fn ($q) => $q->withoutGlobalScope('visibility')->select('id', 'name'), 'projectManager:id,name'])
                ->orderByRaw('end_date IS NULL')->orderBy('end_date')->limit(self::ROWS)->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'client' => $p->client?->name,
                    'manager' => $p->projectManager?->name,
                    'progress' => $user->role === 'client' && $p->shouldHideProgressFromClient() ? null : (int) $p->progress,
                    'end_date' => $p->end_date?->toDateString(),
                    'late' => (bool) $p->end_date?->lt(today()),
                ])->all(),
        ];
    }

    /**
     * الحالة من سجل تغييراتها. ما تغيّر قبل بدء التسجيل لا يُعرف، فيُستنتج من مواعيد المشروع ويُعدّ في `estimated`.
     */
    private function projectsAsOf(User $user, ?int $clientId, Carbon $day): array
    {
        $date = $day->toDateString();
        // المشروع المسجل متأخراً كان قائماً منذ تاريخ بدايته
        $projects = DashboardWorkScopeQueries::projectsQuery($user, $clientId)
            ->where(fn ($q) => $q->where('projects.created_at', '<=', $day)->orWhereDate('projects.start_date', '<=', $date))
            ->with(['client' => fn ($q) => $q->withoutGlobalScope('visibility')->select('id', 'name'), 'projectManager:id,name'])
            ->get()->keyBy('id');

        $logs = AuditLog::query()->where('model_type', Project::class)->where('action', 'status_changed')
            ->whereIn('model_id', $projects->keys())->orderBy('id')->get(['id', 'model_id', 'old_values', 'created_at']);
        $tracked = ($first = $logs->first()) && $first->created_at->lte($day);
        $next = $logs->filter(fn ($log) => $log->created_at->gt($day))->unique('model_id')->keyBy('model_id');

        $estimated = 0;
        foreach ($projects as $p) {
            $status = $next[$p->id]->old_values['status'] ?? $p->status;
            if (! $tracked && $p->updated_at?->gt($day)) {
                $estimated++;
                $status = match (true) {
                    in_array($status, ['in_progress', 'completed'], true) && $p->start_date?->gt($day) => 'planning',
                    $status === 'completed' && $p->end_date?->gt($day) => 'in_progress',
                    default => $status,
                };
            }
            $p->setAttribute('status', $status);
        }
        $late = fn (Project $p) => ! in_array($p->status, ['completed', 'cancelled'], true) && $p->end_date && $p->end_date->toDateString() < $date;
        $counts = $projects->countBy('status');

        return [
            'total' => $projects->count(),
            'active' => (int) ($counts['in_progress'] ?? 0),
            'late' => $projects->filter($late)->count(),
            'estimated' => $estimated,
            'by_status' => collect(self::PROJECT_STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])
                ->where('count', '>', 0)->values()->all(),
            'rows' => $projects->where('status', 'in_progress')->sortBy(fn (Project $p) => $p->end_date?->toDateString() ?? '9999')->take(self::ROWS)
                ->load(['tasks' => fn ($q) => $q->where('tasks.status', '!=', 'cancelled')->where('tasks.created_at', '<=', $day)])
                ->map(fn (Project $p) => [
                    'id' => $p->id, 'name' => $p->name, 'client' => $p->client?->name, 'manager' => $p->projectManager?->name,
                    'progress' => $user->role === 'client' && $p->shouldHideProgressFromClient() ? null : $this->progressAsOf($p, $day),
                    'end_date' => $p->end_date?->toDateString(),
                    'late' => $late($p),
                ])->values()->all(),
        ];
    }

    /** متوسط إنجاز المهام يومها؛ المهمة التي عُدّلت بعده ولم تكن مكتملة تُحسب صفراً. */
    private function progressAsOf(Project $project, Carbon $day): ?int
    {
        if ($project->tasks->isEmpty()) {
            return $project->updated_at?->lte($day) ? (int) $project->progress : null;
        }

        return (int) round($project->tasks->avg(fn ($t) => match (true) {
            $t->status === 'completed' => $t->completed_at?->gt($day) ? 0 : 100,
            $t->updated_at?->gt($day) => 0,
            default => (int) $t->progress,
        }));
    }

    private function tasks(User $user, ?int $clientId): array
    {
        $query = fn () => DashboardWorkScopeQueries::tasksQuery($user, $clientId);
        $open = fn () => $query()->whereNotIn('status', ['completed', 'cancelled']);

        return [
            'open' => $open()->count(),
            'completed' => $query()->where('status', 'completed')->count(),
            'overdue' => $query()->overdue()->count(),
            'due_week' => $open()->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(7))->count(),
            'rows' => $open()->whereNotNull('due_date')->with(['project:id,name', 'assignedUser:id,name'])
                ->orderBy('due_date')->limit(self::ROWS)->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'project' => $t->project?->name,
                    'assignee' => $t->assignedUser?->name,
                    'due_date' => $t->due_date->toDateString(),
                    'overdue_days' => $t->overdue_days,
                    'status' => $t->status_label,
                ])->all(),
        ];
    }

    private function tasksAsOf(User $user, ?int $clientId, Carbon $day): array
    {
        $date = $day->toDateString();
        $open = fn () => DashboardWorkScopeQueries::tasksQuery($user, $clientId)->where('tasks.created_at', '<=', $day)
            ->where(fn ($q) => $q->whereNotIn('tasks.status', ['completed', 'cancelled'])
                ->orWhere(fn ($q) => $q->where('tasks.status', 'completed')->whereDate('tasks.completed_at', '>', $date)));

        return [
            'open' => $open()->count(),
            'overdue' => $open()->whereDate('due_date', '<', $date)->count(),
            'due_week' => $open()->whereDate('due_date', '>=', $date)->whereDate('due_date', '<=', $day->copy()->addDays(7)->toDateString())->count(),
            'rows' => $open()->whereNotNull('due_date')->with(['project:id,name', 'assignedUser:id,name'])
                ->orderBy('due_date')->limit(self::ROWS)->get()
                ->map(fn ($t) => [
                    'id' => $t->id, 'name' => $t->name, 'project' => $t->project?->name, 'assignee' => $t->assignedUser?->name,
                    'due_date' => $t->due_date->toDateString(),
                    'overdue_days' => max(0, (int) round($t->due_date->copy()->startOfDay()->diffInDays($day->copy()->startOfDay()))),
                    'status' => null,
                ])->all(),
        ];
    }

    /** السريان بتواريخ العقد نفسه لا بحالته الحالية. */
    private function contractsAsOf(User $user, ?int $clientId, Carbon $day): array
    {
        $running = DashboardWorkScopeQueries::contractsQuery($user, $clientId)->whereIn('contracts.status', ['active', 'completed', 'expired'])
            ->whereDate('contracts.start_date', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('contracts.end_date')->orWhereDate('contracts.end_date', '>=', $day->toDateString()));

        return ['active_contracts' => (clone $running)->count(), 'total_revenue' => (float) $running->sum('contracts.value')];
    }

    private function finance(User $user, ?int $clientId, ?Carbon $asOf = null): array
    {
        $isClient = $user->role === 'client';
        $branchId = $isClient ? null : FinanceBranch::lockedTo($user);
        $scope = fn (Builder $q) => FinanceBranch::limit($q, $branchId)
            ->when($isClient, fn ($q) => $clientId ? $q->where('client_id', $clientId) : $q->whereRaw('1 = 0'));

        $date = $asOf?->toDateString();
        $day = ($asOf ?? today())->copy()->startOfDay();

        // shortcut: كل الفواتير المفتوحة في الذاكرة كما في FinanceOverviewService::receivables؛ يُجمَّع في SQL إذا صارت بالآلاف
        $open = $scope(Invoice::query())
            ->when(! $date, fn ($q) => $q->whereIn('status', self::OPEN_INVOICES))
            // المدفوعة بعد ذلك اليوم كانت ما تزال مفتوحة فيه
            ->when($date, fn ($q) => $q->whereDate('invoice_date', '<=', $date)->where(fn ($q) => $q->whereIn('status', self::OPEN_INVOICES)
                ->orWhere(fn ($q) => $q->where('status', 'paid')->where(fn ($q) => $q->whereDate('paid_date', '>', $date)
                    ->orWhereHas('payments', fn ($p) => $p->where('status', 'completed')->whereDate('payment_date', '>', $date))))))
            ->with(['client' => fn ($q) => $q->withoutGlobalScope('visibility')->select('id', 'name')])
            ->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'completed')->when($date, fn ($p) => $p->whereDate('payment_date', '<=', $date))], 'amount')->withCredited($asOf)
            ->get()
            ->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->invoice_number,
                'client' => $i->client?->name ?? $i->client_name,
                'remaining' => $i->toEgp(max(0, (float) $i->total - (float) $i->credited_total - (float) $i->paid_total)),
                'due_date' => $i->due_date?->toDateString(),
                'late' => (bool) $i->due_date?->lt($day),
            ])->where('remaining', '>', 0);

        $until = fn ($from) => $asOf ? $from->copy()->endOfMonth()->min($asOf) : $from->copy()->endOfMonth();
        $collected = fn ($from) => (float) $scope(Payment::query())->where('status', 'completed')
            ->whereBetween('payment_date', [$from, $until($from)])->sum(DB::raw('amount * exchange_rate'));
        $trend = collect(range(5, 0))->map(fn ($i) => $day->copy()->startOfMonth()->subMonths($i))->map(fn ($from) => [
            'month' => $from->toDateString(),
            'invoiced' => (float) $scope(Invoice::query())->whereIn('status', [...self::OPEN_INVOICES, 'paid'])
                ->whereBetween('invoice_date', [$from, $until($from)])->sum(DB::raw('total * exchange_rate')),
            'collected' => $collected($from),
        ]);

        return [
            'due_total' => round($open->sum('remaining'), 2),
            'due_count' => $open->count(),
            'late_total' => round($open->where('late', true)->sum('remaining'), 2),
            'late_count' => $open->where('late', true)->count(),
            'trend' => $trend->all(),
            'rows' => $open->sortBy(fn ($i) => $i['due_date'] ?? '9999')->take(self::ROWS)->values()->all(),
            'payments' => $scope(Payment::query())->where('status', 'completed')
                ->when($date, fn ($q) => $q->whereDate('payment_date', '<=', $date))
                ->with(['client' => fn ($q) => $q->withoutGlobalScope('visibility')->select('id', 'name')])
                ->latest('payment_date')->latest('id')->limit(self::ROWS)->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id, 'client' => $p->client?->name ?? $p->client_name,
                    'amount' => $p->toEgp($p->amount), 'method' => $p->payment_method_label, 'date' => $p->payment_date?->toDateString(),
                ])->all(),
        ];
    }

    private function stock(): array
    {
        return [
            'items' => InventoryItem::count(),
            'low' => InventoryItem::lowStock()->count(),
            'low_enabled' => InventoryItem::lowStockThreshold() !== null,
            'rows' => InventoryItem::lowStock()->with('warehouse:id,name')->orderByRaw(InventoryItem::FREE_SQL)->limit(self::ROWS)->get()
                ->map(fn (InventoryItem $i) => [
                    'id' => $i->id, 'name' => $i->name, 'warehouse' => $i->warehouse?->name, 'free' => $i->free_quantity, 'unit' => $i->unit,
                ])->all(),
        ];
    }

    /** الرصيد يومها = «الكمية قبل» في أول حركة بعده. المحجوز لا تاريخ له فيُستخدم الحالي. */
    private function stockAsOf(Carbon $day): array
    {
        $threshold = InventoryItem::lowStockThreshold();
        // shortcut: كل الأصناف والحركات بعد اليوم في الذاكرة؛ يُجمَّع في SQL إذا صارت بعشرات الآلاف
        $next = StockMovement::query()->where('movement_date', '>', $day)->orderBy('movement_date')->orderBy('id')
            ->get(['id', 'item_id', 'previous_quantity'])->unique('item_id')->pluck('previous_quantity', 'item_id');
        $items = InventoryItem::query()->with('warehouse:id,name')
            ->where(fn ($q) => $q->where('created_at', '<=', $day)->orWhereIn('id', StockMovement::query()->where('movement_date', '<=', $day)->select('item_id')))->get()
            ->map(fn (InventoryItem $i) => [
                'id' => $i->id, 'name' => $i->name, 'warehouse' => $i->warehouse?->name, 'unit' => $i->unit,
                'free' => (int) ($next[$i->id] ?? $i->quantity) - (int) $i->reserved_quantity,
            ]);
        $low = $threshold === null ? collect() : $items->where('free', '<=', $threshold)->sortBy('free');

        return ['items' => $items->count(), 'low' => $low->count(), 'low_enabled' => $threshold !== null, 'rows' => $low->take(self::ROWS)->values()->all()];
    }
}
