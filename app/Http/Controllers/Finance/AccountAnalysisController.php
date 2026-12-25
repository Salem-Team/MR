<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntryLine;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AccountAnalysisController extends Controller
{
    public function store(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $data = $request->validateForm([
            'name' => 'required|string|max:150',
            'parent_id' => 'nullable|integer',
        ]);
        $parentId = $data['parent_id'] ?? null;
        // الخاص يتبع عامّاً من نفس الحساب فقط، ولا مستوى ثالث
        abort_if($parentId && ! AccountAnalysis::where('account_id', $chartOfAccount->id)->whereNull('parent_id')->whereKey($parentId)->exists(), 422);

        AccountAnalysis::create([
            'tenant_id' => $chartOfAccount->tenant_id,
            'account_id' => $chartOfAccount->id,
            'parent_id' => $parentId,
            'name' => $data['name'],
        ]);

        return back()->with('success', 'تم إضافة التحليل');
    }

    public function destroy(ChartOfAccount $chartOfAccount, AccountAnalysis $analysis)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        abort_unless($analysis->account_id === $chartOfAccount->id, 404);

        $ids = AccountAnalysis::where('parent_id', $analysis->id)->pluck('id')->push($analysis->id);
        // الجداول مباشرة: المحذوف مؤقتاً ما زال يشير للتحليل
        $used = collect(['journal_entry_lines', 'expenses', 'custody_expenses'])
            ->contains(fn (string $table) => DB::table($table)->whereIn('analysis_id', $ids)->exists());
        if ($used) {
            return back()->withErrors(['analysis' => 'التحليل مستخدم في حركات ولا يمكن حذفه']);
        }
        $analysis->delete();

        return back()->with('success', 'تم حذف التحليل');
    }

    /** تجميع القيود المرحّلة حسب اسم التحليل العام عبر كل الحسابات. */
    public function report(Request $request)
    {
        $data = $request->validate(['start_date' => 'nullable|date', 'end_date' => 'nullable|date', 'general' => 'nullable|string']);
        $start = Carbon::parse($data['start_date'] ?? now()->startOfMonth())->toDateString();
        $end = Carbon::parse($data['end_date'] ?? now()->endOfMonth())->toDateString();

        $analyses = AccountAnalysis::with('parent')->get()->keyBy('id');
        $totals = JournalEntryLine::whereIn('analysis_id', $analyses->keys())
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')
                ->whereDate('entry_date', '>=', $start)->whereDate('entry_date', '<=', $end))
            ->selectRaw('analysis_id, SUM(debit_amount) as debit, SUM(credit_amount) as credit')
            ->groupBy('analysis_id')->get();
        $accounts = ChartOfAccount::whereIn('id', $analyses->pluck('account_id'))->get()->keyBy('id');
        $parents = $analyses->pluck('parent_id')->filter()->flip();

        $sum = fn ($rows) => [
            'debit' => round($rows->sum('debit'), 2),
            'credit' => round($rows->sum('credit'), 2),
            'net' => round($rows->sum('debit') - $rows->sum('credit'), 2),
        ];
        $rows = $totals->map(function ($total) use ($analyses, $accounts, $parents) {
            $analysis = $analyses[$total->analysis_id];
            $account = $accounts->get($analysis->account_id);

            return [
                'id' => $analysis->id,
                'account_id' => $analysis->account_id,
                'account' => $account ? $account->account_code.' - '.$account->account_name : '—',
                'general' => trim($analysis->parent?->name ?? $analysis->name),
                'special' => $analysis->parent ? $analysis->name : null,
                // دفتر الأستاذ يضم للعام ما تحته: لا نربط سطراً يختلف مجموعه هناك
                'linkable' => ! $parents->has($analysis->id),
                'debit' => (float) $total->debit,
                'credit' => (float) $total->credit,
                'net' => round($total->debit - $total->credit, 2),
            ];
        });
        $general = $data['general'] ?? null;
        $shown = $general ? $rows->where('general', $general) : $rows;

        return Inertia::render('Finance/Reports/Analyses', [
            'groups' => $shown->groupBy('general')->map(fn ($group, $name) => [
                'name' => (string) $name,
                'rows' => $group->sortBy([['special', 'asc'], ['account', 'asc']])->values(),
            ] + $sum($group))->sortBy('name')->values(),
            'totals' => $sum($shown),
            'generals' => $analyses->whereNull('parent_id')->map(fn ($a) => trim($a->name))->unique()->sort()->values(),
            'filters' => ['start_date' => $start, 'end_date' => $end, 'general' => $general],
        ]);
    }
}
