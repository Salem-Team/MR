<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Finance\JournalEntry;
use App\Models\Project;
use App\Support\FinanceBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RevenueReportController extends Controller
{
    /** تقرير الإيرادات من بنود القيود المرحّلة، بالتاريخ والمشروع والعميل. */
    public function index(Request $request): InertiaResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $filters = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'project_id' => 'nullable|integer',
            'client_id' => 'nullable|integer',
        ]);
        $filters['start_date'] ??= now()->startOfYear()->toDateString();
        $filters['end_date'] ??= now()->toDateString();

        // مرجع القيد العكسي هو مرجع قيده الأصلي
        $type = DB::raw('COALESCE(o.reference_type, journal_entries.reference_type)');
        $ref = DB::raw('COALESCE(o.reference_id, journal_entries.reference_id)');

        $client = 'COALESCE(i.client_id, p.client_id, cf.client_id, pr.client_id)';
        $project = 'COALESCE(i.project_id, cc.project_id)';

        $query = JournalEntry::query()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'journal_entries.reference_id')
                ->where('journal_entries.reference_type', '=', 'journal_entry_reversal'))
            ->leftJoin('invoices as i', fn ($j) => $j->on($ref, '=', 'i.id')->where($type, '=', 'invoice'))
            ->leftJoin('payments as p', fn ($j) => $j->on($ref, '=', 'p.id')->where($type, '=', 'payment'))
            ->leftJoin('client_file_invoice_payments as fp', fn ($j) => $j->on($ref, '=', 'fp.id')->where($type, '=', 'client_file_invoice_payment'))
            ->leftJoin('client_files as cf', 'cf.id', '=', 'fp.client_file_id')
            ->leftJoin('cost_centers as cc', 'cc.id', '=', 'l.cost_center_id')
            ->leftJoin('projects as pr', 'pr.id', '=', DB::raw($project))
            ->where('journal_entries.status', 'posted')
            ->where('a.account_type', 'revenue')
            ->where(fn ($q) => $q->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'))
            ->whereBetween('journal_entries.entry_date', [Carbon::parse($filters['start_date'])->toDateString(), Carbon::parse($filters['end_date'])->endOfDay()->toDateTimeString()])
            ->when(FinanceBranch::current($request), fn ($q, $id) => $q->where('l.branch_id', $id))
            ->when($filters['project_id'] ?? null, fn ($q, $id) => $q->where(DB::raw($project), (int) $id))
            ->when($filters['client_id'] ?? null, fn ($q, $id) => $q->where(DB::raw($client), (int) $id))
            ->toBase();

        $byClient = $query->clone()->selectRaw("{$client} as client_id, COUNT(*) as count, SUM(l.credit_amount - l.debit_amount) as amount")
            ->groupByRaw($client)->orderByDesc('amount')->get();
        $rows = $query->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')->orderBy('l.id')
            ->selectRaw("l.id, journal_entries.id as entry_id, journal_entries.entry_date, journal_entries.entry_number,
                l.description, a.account_code, a.account_name, l.credit_amount - l.debit_amount as amount,
                {$client} as client_id, {$project} as project_id")
            ->paginate(50, total: (int) $byClient->sum('count'))->withQueryString();

        $clients = Client::query()->withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']);
        $projects = Project::query()->withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']);
        $clientNames = $clients->pluck('name', 'id');
        $projectNames = $projects->pluck('name', 'id');

        return Inertia::render('Finance/Reports/Revenue', [
            'rows' => $rows->through(fn ($r) => [
                'id' => $r->id,
                'entry_id' => $r->entry_id,
                'date' => substr((string) $r->entry_date, 0, 10),
                'entry_number' => $r->entry_number,
                'description' => $r->description,
                'account' => $r->account_code.' - '.$r->account_name,
                'client' => $clientNames[$r->client_id] ?? 'غير محدد',
                'project' => $projectNames[$r->project_id] ?? 'غير محدد',
                'amount' => round((float) $r->amount, 2),
            ]),
            'total' => round((float) $byClient->sum('amount'), 2),
            'byClient' => $byClient->take(10)->map(fn ($r) => ['name' => $clientNames[$r->client_id] ?? 'غير محدد', 'amount' => round((float) $r->amount, 2)]),
            'clients' => $clients->whereNull('deleted_at')->values(),
            'projects' => $projects->whereNull('deleted_at')->values(),
            'filters' => $filters,
        ]);
    }
}
