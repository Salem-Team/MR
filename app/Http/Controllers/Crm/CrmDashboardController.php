<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\CrmOption;
use App\Models\Deal;
use App\Models\Finance\PriceQuote;
use App\Models\LeadStatus;
use App\Models\User;
use App\Services\ClientService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CrmDashboardController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('crm.deals.view');

        $branchId = $request->integer('branch_id') ?: null;
        $grain = in_array($request->query('grain'), ['day', 'week'], true) ? $request->query('grain') : 'month';
        $source = in_array($request->query('source'), CrmOption::names('lead_source'), true) ? $request->query('source') : null;
        $created = in_array($request->query('created'), ['today', 'week', 'month', 'last_month'], true) ? $request->query('created') : null;
        $statusId = $request->integer('lead_status_id') ?: null;
        $user = $request->user();
        $blind = $user->isMoneyBlind(); // لا قيم صفقات للأدوار العمياء مالياً
        // نفس نطاق رؤية العملاء في قائمة العملاء
        $visible = fn ($q) => $q
            ->when($user->shouldLimitClientsToWorkAssignments(), fn ($q) => $q->whereAccessibleToEmployeeViaProjects($user))
            ->when(! $user->shouldLimitClientsToWorkAssignments() && $user->shouldScopeQueriesToBranch(), fn ($q) => $q->where('clients.branch_id', $user->branch_id));
        // فلاتر اللوحة (ما عدا الفرع) بنفس تعريف قائمة العملاء
        $narrow = fn ($q, ?string $period) => $q
            ->when($statusId, fn ($q) => $q->where('clients.lead_status_id', $statusId))
            ->tap(fn ($q) => ClientService::applyPanelFilters($q, ['source' => $source, 'created' => $period]));
        // baseQ بدون فلتر الفترة: الرسم البياني له محوره الزمني
        $baseQ = fn () => $narrow($visible(Client::query()), null)->when($branchId, fn ($q) => $q->where('clients.branch_id', $branchId));
        $clientsQ = fn () => $narrow($baseQ(), $created);
        $dealsQ = fn () => Deal::query()->whereIn('client_id', $clientsQ()->select('clients.id'));

        $open = ['qualification', 'proposal', 'negotiation'];
        $monthStart = now()->startOfMonth();

        // الصفقات حسب المرحلة (عدد + قيمة)
        $byStage = $dealsQ()
            ->select('stage', DB::raw('count(*) as cnt'), DB::raw('coalesce(sum(value),0) as total'))
            ->groupBy('stage')->get()->keyBy('stage');
        $stages = collect(Deal::STAGES)->map(fn ($label, $key) => [
            'key' => $key, 'label' => $label,
            'count' => (int) ($byStage[$key]->cnt ?? 0),
            'value' => (float) ($byStage[$key]->total ?? 0),
        ])->values();

        $won = $byStage['won']->cnt ?? 0;
        $lost = $byStage['lost']->cnt ?? 0;

        $deals = [
            'open_count' => $stages->whereIn('key', $open)->sum('count'),
            'open_value' => $stages->whereIn('key', $open)->sum('value'),
            'won_value' => (float) ($byStage['won']->total ?? 0),
            'won_month_value' => (float) $dealsQ()->where('stage', 'won')->where('updated_at', '>=', $monthStart)->sum('value'),
            'win_rate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100, 1) : null,
            'overdue' => $dealsQ()->whereIn('stage', $open)->whereDate('expected_close_date', '<', today())->count(),
        ];

        $closingSoon = $dealsQ()->with('client:id,name', 'owner:id,name')
            ->whereIn('stage', $open)
            ->whereBetween('expected_close_date', [today(), today()->addDays(30)])
            ->orderBy('expected_close_date')->limit(8)->get()
            ->map(fn (Deal $d) => [
                'id' => $d->id, 'stage' => $d->stage, 'title' => $d->title, 'value' => (float) $d->value, 'currency' => $d->currency,
                'stage_label' => Deal::STAGES[$d->stage] ?? $d->stage,
                'date' => $d->expected_close_date?->toDateString(),
                'client' => $d->client?->name, 'owner' => $d->owner?->name,
            ]);

        // العملاء
        // نفس تعريف شريحة "متأخر" في قائمة العملاء ليطابق العدد ما يظهر بعد الضغط
        $overdueClients = $clientsQ();
        ClientService::applySegment($overdueClients, 'overdue');

        $clients = [
            'total' => $clientsQ()->count(),
            'new_month' => $clientsQ()->where('created_at', '>=', $monthStart)->count(),
            'no_assignee' => $clientsQ()->whereNull('assigned_to')->count(),
            'follow_up_due' => $overdueClients->count(),
        ];

        $perStatus = $clientsQ()->select('clients.lead_status_id', DB::raw('count(*) as cnt'))
            ->groupBy('clients.lead_status_id')->pluck('cnt', 'lead_status_id');
        $statuses = LeadStatus::ordered();
        // كل المراحل المفعلة حتى الصفرية، والموقوفة فقط إن بقي فيها عملاء
        $byLeadStatus = $statuses->filter(fn (LeadStatus $s) => $s->is_active || isset($perStatus[$s->id]))
            ->map(fn (LeadStatus $s) => ['id' => $s->id, 'key' => $s->key, 'name' => $s->label, 'color' => $s->color, 'cnt' => (int) ($perStatus[$s->id] ?? 0)])
            ->values();
        if (($none = $clients['total'] - $byLeadStatus->sum('cnt')) > 0) {
            $byLeadStatus->push(['id' => null, 'key' => null, 'name' => 'بدون حالة', 'color' => null, 'cnt' => $none]);
        }

        $bySource = $clientsQ()->select('clients.source', DB::raw('count(*) as cnt'))
            ->groupBy('clients.source')->orderByDesc('cnt')->get()
            ->groupBy(fn ($r) => $r->source ?: 'غير محدد')
            ->map(fn ($rows, $name) => ['name' => $name, 'cnt' => (int) $rows->sum('cnt')])
            ->values();

        // أداء الفريق: أعلى 8 مسؤولين حسب عدد العملاء
        $perAssignee = fn ($q) => $q->whereNotNull('clients.assigned_to')
            ->select('clients.assigned_to', DB::raw('count(*) as cnt'))
            ->groupBy('clients.assigned_to')->pluck('cnt', 'assigned_to');
        $lateQ = $clientsQ();
        ClientService::applySegment($lateQ, 'overdue');
        $late = $perAssignee($lateQ);
        $done = $perAssignee($clientsQ()->whereIn('clients.lead_status_id', $statuses->where('key', 'done')->pluck('id')));
        $top = $perAssignee($clientsQ())->sortDesc()->take(8);
        $names = User::whereIn('id', $top->keys())->pluck('name', 'id');
        $team = $top->map(fn ($cnt, $id) => [
            'id' => $id, 'name' => $names[$id] ?? '—', 'clients' => (int) $cnt,
            'done' => (int) ($done[$id] ?? 0), 'overdue' => (int) ($late[$id] ?? 0),
        ])->values();

        // الفروع: عملاء + صفقات + قيمة الفوز
        $clientsPerBranch = $narrow($visible(Client::query()), $created)->select('clients.branch_id', DB::raw('count(*) as cnt'))->groupBy('clients.branch_id')->pluck('cnt', 'branch_id');
        $dealsPerBranch = Deal::query()
            ->join('clients', 'clients.id', '=', 'deals.client_id')
            ->whereIn('clients.id', $narrow($visible(Client::query()), $created)->select('clients.id'))
            ->whereNull('clients.deleted_at')->whereNull('deals.deleted_at')
            ->select('clients.branch_id',
                DB::raw('count(*) as cnt'),
                DB::raw("coalesce(sum(case when deals.stage = 'won' then deals.value else 0 end),0) as won"))
            ->groupBy('clients.branch_id')->get()->keyBy('branch_id');
        $branches = Branch::when($branchId, fn ($q) => $q->whereKey($branchId))->orderBy('name')->get(['id', 'name', 'is_active'])->map(fn (Branch $b) => [
            'id' => $b->id, 'name' => $b->name, 'active' => (bool) $b->is_active,
            'clients' => (int) ($clientsPerBranch[$b->id] ?? 0),
            'deals' => (int) ($dealsPerBranch[$b->id]->cnt ?? 0),
            'won_value' => (float) ($dealsPerBranch[$b->id]->won ?? 0),
        ])->sortByDesc('clients')->values();

        // اتجاه العملاء والصفقات الجديدة: 30 يوم / 12 أسبوع (من السبت) / 12 شهر
        $bucket = fn ($d) => match ($grain) {
            'day' => $d->format('Y-m-d'),
            'week' => $d->copy()->startOfWeek(Carbon::SATURDAY)->format('Y-m-d'),
            default => $d->format('Y-m-01'),
        };
        $starts = collect(range($grain === 'day' ? 29 : 11, 0))->map(fn ($i) => match ($grain) {
            'day' => now()->subDays($i)->startOfDay(),
            'week' => now()->subWeeks($i)->startOfWeek(Carbon::SATURDAY),
            default => now()->subMonthsNoOverflow($i)->startOfMonth(),
        });
        $since = $starts->first();
        $perBucket = function ($dates) use ($starts, $bucket) {
            $counts = $dates->countBy($bucket);

            return $starts->map(fn ($s) => $counts[$bucket($s)] ?? 0)->all();
        };
        $trend = [
            'labels' => $starts->map($bucket)->all(),
            'clients' => $perBucket($baseQ()->where('clients.created_at', '>=', $since)->pluck('created_at')),
            'deals' => $perBucket(Deal::query()->whereIn('client_id', $baseQ()->select('clients.id'))->where('created_at', '>=', $since)->pluck('created_at')),
        ];

        // آخر ملفات العملاء (مستندات + متطلبات): تتطلب صلاحية عرض العملاء، لا الصفقات فقط
        $hiddenTypes = ClientDocument::hiddenTypesFor($user);
        $latestDocuments = ! $user->can('viewAny', \App\Models\Client::class) ? collect() : ClientDocument::query()
            ->with('client:id,name', 'uploader:id,name')
            ->whereIn('client_id', $clientsQ()->select('clients.id'))
            ->when($hiddenTypes, fn ($q) => $q->where(fn ($q) => $q->whereNull('file_type')->orWhereNotIn('file_type', $hiddenTypes)))
            ->latest()->latest('id')->limit(10)->get()
            ->map(fn (ClientDocument $d) => [
                'id' => $d->id, 'name' => $d->name, 'file_type' => $d->file_type, 'url' => $d->download_url,
                'client_id' => $d->client_id, 'client' => $d->client?->name, 'uploader' => $d->uploader?->name,
                'date' => $d->created_at?->toDateString(),
            ]);

        $contracts = $this->contractsSummary($user, $clientsQ, $blind);

        if ($blind) {
            $deals = array_merge($deals, ['open_value' => null, 'won_value' => null, 'won_month_value' => null]);
            $stages = $stages->map(fn ($s) => array_merge($s, ['value' => null]));
            $closingSoon = $closingSoon->map(fn ($d) => array_merge($d, ['value' => null]));
            $branches = $branches->map(fn ($b) => array_merge($b, ['won_value' => null]));
        }

        return Inertia::render('Crm/Dashboard', array_merge(compact('deals', 'clients', 'stages', 'byLeadStatus', 'bySource', 'team', 'branches', 'trend', 'closingSoon', 'latestDocuments', 'contracts'), [
            'filters' => ['branch_id' => $branchId, 'created' => $created, 'source' => $source, 'lead_status_id' => $statusId, 'grain' => $grain],
            'sourceOptions' => CrmOption::names('lead_source'),
            'statusOptions' => $statuses->where('is_active', true)->map(fn (LeadStatus $s) => ['id' => $s->id, 'name' => $s->label])->values(),
            'branchOptions' => Branch::orderBy('name')->get(['id', 'name']),
        ]));
    }

    /** عقود الـCRM (3D + BOQ + Cost Plus) لنفس العملاء الظاهرين في اللوحة؛ null لمن لا يملك صلاحية العقود. */
    private function contractsSummary(User $user, \Closure $clientsQ, bool $blind): ?array
    {
        if ($user->role === 'client' || ! $user->can('work.contracts.view')) {
            return null;
        }
        $ids = fn () => $clientsQ()->select('clients.id');
        // نفس تقسيم صفحة العقود: كل ما ليس Cost Plus يُعد BOQ
        $sets = [
            'boq' => fn () => Contract::query()->whereIn('client_id', $ids())
                ->where(fn ($q) => $q->whereNull('execution_type')->orWhere('execution_type', '!=', 'cost_plus')),
            'cost_plus' => fn () => Contract::query()->whereIn('client_id', $ids())->where('execution_type', 'cost_plus'),
        ];
        if ($user->can('finance.price_quotes.view')) {
            $sets = ['3d' => fn () => PriceQuote::query()->whereNotNull('offer')->whereIn('client_id', $ids())] + $sets;
        }

        $kinds = [];
        $latest = collect();
        foreach ($sets as $kind => $query) {
            $is3d = $kind === '3d';
            $kinds[] = [
                'key' => $kind,
                'count' => $query()->count(),
                'value' => $blind ? null : (float) $query()->sum($is3d ? 'total' : 'value'),
            ];
            $latest = $latest->concat($query()->with('client:id,name')->latest()->latest('id')->limit(8)->get()->map(fn ($c) => [
                'id' => $c->id, 'kind' => $kind,
                'number' => $is3d ? $c->quote_number : ($c->contract_number ?: '#'.$c->id),
                'client' => $c->client?->name ?? ($is3d ? $c->client_name : null),
                'value' => $blind ? null : (float) ($is3d ? $c->total : $c->value),
                'status' => $c->status,
                'date' => $c->created_at?->toDateString(),
                'at' => $c->created_at?->timestamp ?? 0,
            ]));
        }

        return ['kinds' => $kinds, 'latest' => $latest->sortByDesc('at')->take(8)->values()->all()];
    }
}
