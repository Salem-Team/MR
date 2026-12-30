<?php

namespace App\Http\Controllers\Finance;

use App\Exports\SimpleTableExport;
use App\Http\Controllers\Controller;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntryLine;
use App\Support\AccountLog;
use App\Support\Boq\BoqAccountGuide;
use App\Support\FinanceBranch;
use App\Support\Pdf\PdfExportHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class AccountAnalysisController extends Controller
{
    private const BOQ_PARENT = 'تكلفة أعمال المقايسة';

    public function store(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $data = $this->validated($request, $chartOfAccount);
        $analysis = AccountAnalysis::create($data + ['tenant_id' => $chartOfAccount->tenant_id, 'account_id' => $chartOfAccount->id]);
        AccountLog::write($chartOfAccount, 'analysis', null, null, "إضافة تحليل: {$analysis->label}");

        return back()->with('success', 'تم إضافة التحليل');
    }

    /** تغيير الاسم، أو نقل الخاص لعام آخر بالسحب؛ حركاته تنتقل معه لأنها مسجلة عليه. */
    public function update(Request $request, ChartOfAccount $chartOfAccount, AccountAnalysis $analysis)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        abort_unless($analysis->account_id === $chartOfAccount->id, 404);
        $old = $analysis->label;
        $analysis->update($this->validated($request, $chartOfAccount, $analysis));
        AccountLog::write($chartOfAccount, 'analysis', null, null, "تعديل تحليل: {$old} ← {$analysis->fresh('parent')->label}");

        return back()->with('success', 'تم تعديل التحليل');
    }

    private function validated(Request $request, ChartOfAccount $account, ?AccountAnalysis $analysis = null): array
    {
        $data = $request->validateForm([
            'name' => 'required|string|max:150',
            'parent_id' => 'nullable|integer',
        ]) + ['parent_id' => null];
        $data['name'] = Str::squish($data['name']);
        // الخاص يتبع عامّاً من نفس الحساب فقط، ولا مستوى ثالث
        abort_if($data['parent_id'] && ! AccountAnalysis::where('account_id', $account->id)->whereNull('parent_id')->whereKey($data['parent_id'])->exists(), 422);
        $siblings = AccountAnalysis::where('account_id', $account->id)->when($analysis, fn ($q) => $q->whereKeyNot($analysis->id));
        $error = match (true) {
            $data['parent_id'] && $analysis && ((int) $data['parent_id'] === $analysis->id || AccountAnalysis::where('parent_id', $analysis->id)->exists()) => 'تحليل عام تحته تحليلات خاصة لا يصبح خاصاً',
            $siblings->where('parent_id', $data['parent_id'])->where('name', $data['name'])->exists() => 'يوجد تحليل بنفس الاسم',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        return $data;
    }

    /** أسماء حسابات دليل المقايسة (قد يتكرر الحساب في الدليل). */
    public static function boqTrades(): array
    {
        return collect(BoqAccountGuide::trades())->map(fn ($t) => Str::squish($t['trade']))->unique()->values()->all();
    }

    /** من دليل المقايسة: البيان الفرعي تحليل عام، ونوع الصرف تحليل خاص تحته. التكرار لا يضيف شيئاً. */
    public function importFromBoq(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $data = $request->validateForm(['trade' => ['required', Rule::in(self::boqTrades())]]);

        $added = DB::transaction(fn () => $this->addBoqAnalyses($chartOfAccount, $data['trade']));
        if ($added) {
            AccountLog::write($chartOfAccount, 'analysis', null, null, "إضافة {$added} تحليل من المقايسة: {$data['trade']}");
        }

        return back()->with('success', $added ? "تم إضافة {$added} تحليل من المقايسة" : 'بنود هذا الحساب مضافة من قبل');
    }

    /** حساب مصروفات لكل حساب في دليل المقايسة بتحليلاته؛ الموجود بنفس الاسم يُستخدم ولا يتكرر. */
    public function createBoqAccounts(Request $request)
    {
        $this->authorize('finance.chart_of_accounts.create');
        $this->authorize('finance.chart_of_accounts.edit');
        $tenantId = $request->user()->tenant_id;

        [$accounts, $analyses] = DB::transaction(function () use ($tenantId) {
            $existing = ChartOfAccount::where('account_type', 'expenses')
                ->where(fn ($q) => $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id'))
                ->get()->keyBy(fn ($a) => self::nameKey($a->account_name));
            // رمز الحساب فريد على مستوى القاعدة كلها
            $used = ChartOfAccount::withoutGlobalScopes()->pluck('account_code')->flip();
            $code = 5700;
            $create = function (string $name, array $extra = []) use (&$code, $used, $tenantId) {
                while ($used->has((string) $code)) {
                    $code++;
                }

                return ChartOfAccount::create($extra + [
                    'tenant_id' => $tenantId, 'account_code' => (string) $code++, 'account_name' => $name,
                    'account_type' => 'expenses', 'normal_balance' => 'Debit', 'is_active' => true,
                    'opening_balance' => 0, 'current_balance' => 0, 'accepts_costs' => true,
                    'activity_type' => 'operating', 'statement_impact' => 'income_statement',
                ]);
            };

            $parent = null;
            $accounts = $analyses = 0;
            foreach (self::boqTrades() as $trade) {
                $account = $existing->get(self::nameKey($trade));
                if (! $account) {
                    $parent ??= $existing->get(self::nameKey(self::BOQ_PARENT)) ?? $create(self::BOQ_PARENT, ['level' => 1]);
                    $account = $create($trade, ['parent_account_id' => $parent->id, 'level' => 2]);
                    $existing->put(self::nameKey($trade), $account);
                    $accounts++;
                }
                $analyses += $this->addBoqAnalyses($account, $trade);
            }

            return [$accounts, $analyses];
        });

        return back()->with('success', $accounts || $analyses
            ? "تم إنشاء {$accounts} حساب و{$analyses} تحليل من المقايسة"
            : 'حسابات المقايسة موجودة من قبل');
    }

    private function addBoqAnalyses(ChartOfAccount $account, string $trade): int
    {
        $items = collect(BoqAccountGuide::trades())
            ->filter(fn ($t) => Str::squish($t['trade']) === $trade)
            ->flatMap(fn ($t) => $t['items'])
            ->map(fn ($name) => Str::limit(Str::squish($name), 150, ''))->filter()->unique();
        $types = collect(BoqAccountGuide::expenseTypes())->map(fn ($name) => Str::limit(Str::squish($name), 150, ''))->unique();

        $add = fn (string $name, ?int $parentId) => AccountAnalysis::firstOrCreate(
            ['account_id' => $account->id, 'parent_id' => $parentId, 'name' => $name],
            ['tenant_id' => $account->tenant_id],
        );
        $count = 0;
        foreach ($items as $item) {
            $general = $add($item, null);
            $count += (int) $general->wasRecentlyCreated;
            foreach ($types as $type) {
                $count += (int) $add($type, $general->id)->wasRecentlyCreated;
            }
        }

        return $count;
    }

    /** أعمال/اعمال والهمزات و«ال» تُكتب بأكثر من شكل. */
    private static function nameKey(string $name): string
    {
        return preg_replace(['/^اعمال /u', '/^ال/u'], '', str_replace(['أ', 'إ', 'آ'], 'ا', Str::squish($name)));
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
        $label = $analysis->label;
        $analysis->delete();
        AccountLog::write($chartOfAccount, 'analysis', null, null, "حذف تحليل: {$label}");

        return back()->with('success', 'تم حذف التحليل');
    }

    /** تجميع القيود المرحّلة حسب اسم التحليل العام عبر كل الحسابات. */
    public function report(Request $request)
    {
        return Inertia::render('Finance/Reports/Analyses', $this->reportData($request));
    }

    /** ملف PDF أو Excel بنفس أرقام الشاشة وفلاترها. */
    public function exportReport(Request $request)
    {
        $format = $request->validate(['format' => 'required|in:pdf,xlsx'])['format'];
        ['groups' => $groups, 'totals' => $totals, 'filters' => $filters] = $this->reportData($request);
        if ($groups->isEmpty()) {
            return back()->with('error', __('exports.finance_no_data'));
        }

        $columns = ['التحليل العام', 'التحليل الخاص', 'الحساب', 'مدين', 'دائن', 'الصافي'];
        $amounts = fn (array $r) => $format === 'xlsx'
            ? [$r['debit'], $r['credit'], $r['net']]
            : array_map(fn ($v) => number_format($v, 2), [$r['debit'], $r['credit'], $r['net']]);
        $rows = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = [$group['name'], $row['special'] ?? 'بدون تحليل خاص', $row['account'], ...$amounts($row)];
            }
            $rows[] = ['إجمالي '.$group['name'], '', '', ...$amounts($group)];
        }
        $rows[] = ['الإجمالي', '', '', ...$amounts($totals)];
        $name = "analyses_{$filters['start_date']}_{$filters['end_date']}.{$format}";

        if ($format === 'xlsx') {
            return Excel::download(new SimpleTableExport($columns, $rows, 'تقرير التحليل'), $name);
        }

        return PdfExportHelper::generatePdf('exports.table-pdf', [
            'title' => 'تقرير التحليل العام والخاص',
            'columns' => $columns,
            'rows' => $rows,
            'filters' => ['من' => $filters['start_date'], 'إلى' => $filters['end_date'], 'التحليل العام' => $filters['general'] ?? 'الكل'],
        ], 'a4', 'landscape')->download($name);
    }

    private function reportData(Request $request): array
    {
        $data = $request->validate(['start_date' => 'nullable|date', 'end_date' => 'nullable|date', 'general' => 'nullable|string']);
        $start = Carbon::parse($data['start_date'] ?? now()->startOfMonth())->toDateString();
        $end = Carbon::parse($data['end_date'] ?? now()->endOfMonth())->toDateString();

        $analyses = AccountAnalysis::with('parent')->get()->keyBy('id');
        $totals = JournalEntryLine::whereIn('analysis_id', $analyses->keys())
            ->when(FinanceBranch::current($request), fn ($q, $id) => $q->where('branch_id', $id))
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

        return [
            'groups' => $shown->groupBy('general')->map(fn ($group, $name) => [
                'name' => (string) $name,
                'rows' => $group->sortBy([['special', 'asc'], ['account', 'asc']])->values(),
            ] + $sum($group))->sortBy('name')->values(),
            'totals' => $sum($shown),
            'generals' => $analyses->whereNull('parent_id')->map(fn ($a) => trim($a->name))->unique()->sort()->values(),
            'filters' => ['start_date' => $start, 'end_date' => $end, 'general' => $general],
        ];
    }
}
