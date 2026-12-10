<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Deal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CrmDashboardController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('crm.deals.view');

        $branchId = $request->integer('branch_id') ?: null;
        $monthsBack = in_array($request->integer('months'), [1, 3, 6, 12], true) ? $request->integer('months') : 6;
        $user = $request->user();
        $blind = $user->isMoneyBlind(); // لا قيم صفقات للأدوار العمياء مالياً
        // نفس نطاق رؤية العملاء في قائمة العملاء
        $visible = fn ($q) => $q
            ->when($user->shouldLimitClientsToWorkAssignments(), fn ($q) => $q->whereAccessibleToEmployeeViaProjects($user))
            ->when(! $user->shouldLimitClientsToWorkAssignments() && $user->shouldScopeQueriesToBranch(), fn ($q) => $q->where('clients.branch_id', $user->branch_id));
        $clientsQ = fn () => $visible(Client::query())->when($branchId, fn ($q) => $q->where('clients.branch_id', $branchId));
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
        $clients = [
            'total' => $clientsQ()->count(),
            'new_month' => $clientsQ()->where('created_at', '>=', $monthStart)->count(),
            'no_assignee' => $clientsQ()->whereNull('assigned_to')->count(),
            'follow_up_due' => $clientsQ()->whereNotNull('follow_up_at')->where('follow_up_at', '<=', now())->count(),
        ];

        $byLeadStatus = $clientsQ()
            ->leftJoin('lead_statuses', 'lead_statuses.id', '=', 'clients.lead_status_id')
            ->whereNull('clients.deleted_at')
            ->select(DB::raw("coalesce(lead_statuses.name, 'بدون حالة') as name"), 'lead_statuses.color', DB::raw('count(*) as cnt'))
            ->groupBy('lead_statuses.name', 'lead_statuses.color')->orderByDesc('cnt')->get();

        // الفروع: عملاء + صفقات + قيمة الفوز
        $clientsPerBranch = $visible(Client::query())->select('clients.branch_id', DB::raw('count(*) as cnt'))->groupBy('clients.branch_id')->pluck('cnt', 'branch_id');
        $dealsPerBranch = Deal::query()
            ->join('clients', 'clients.id', '=', 'deals.client_id')
            ->whereIn('clients.id', $visible(Client::query())->select('clients.id'))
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

        // اتجاه آخر 6 شهور
        $months = collect(range($monthsBack - 1, 0))->map(fn ($i) => now()->subMonths($i)->startOfMonth());
        $since = $months->first();
        $perMonth = fn ($dates) => $months->map(fn ($m) => $dates->filter(fn ($d) => $d->format('Y-m') === $m->format('Y-m'))->count())->all();
        $trend = [
            'labels' => $months->map(fn ($m) => $m->format('Y-m'))->all(),
            'clients' => $perMonth($clientsQ()->where('created_at', '>=', $since)->pluck('created_at')),
            'deals' => $perMonth($dealsQ()->where('created_at', '>=', $since)->pluck('created_at')),
        ];

        if ($blind) {
            $deals = array_merge($deals, ['open_value' => null, 'won_value' => null, 'won_month_value' => null]);
            $stages = $stages->map(fn ($s) => array_merge($s, ['value' => null]));
            $closingSoon = $closingSoon->map(fn ($d) => array_merge($d, ['value' => null]));
            $branches = $branches->map(fn ($b) => array_merge($b, ['won_value' => null]));
        }

        return Inertia::render('Crm/Dashboard', array_merge(compact('deals', 'clients', 'stages', 'byLeadStatus', 'branches', 'trend', 'closingSoon'), [
            'filters' => ['branch_id' => $branchId, 'months' => $monthsBack],
            'branchOptions' => Branch::orderBy('name')->get(['id', 'name']),
        ]));
    }
}
