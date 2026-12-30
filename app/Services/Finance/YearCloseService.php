<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use App\Support\FinanceBranch;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** الحسابات الختامية: إقفال إيرادات ومصروفات السنة في الأرباح المرحلة، وفتحها من جديد. */
class YearCloseService
{
    public function __construct(
        private FinanceDocumentService $documents,
        private ReportService $reports,
    ) {}

    /** سنوات الفترات المعرّفة بنتيجتها وحالة إقفالها، الأحدث أولاً. */
    public function years(): Collection
    {
        $last = FiscalPeriod::closedThrough();

        return FiscalPeriod::query()->toBase()->groupBy('fiscal_year')->orderByDesc('fiscal_year')
            ->selectRaw('fiscal_year, MIN(start_date) as start_date, MAX(end_date) as end_date')->get()
            ->map(function ($year) use ($last) {
                [$start, $end] = [Carbon::parse($year->start_date), Carbon::parse($year->end_date)];
                $result = $this->reports->getIncomeStatement(null, $start, $end, false);
                $entry = $this->closingEntry((int) $year->fiscal_year);

                return [
                    'fiscal_year' => (int) $year->fiscal_year,
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'revenue' => round($result['revenue']['total'], 2),
                    'expenses' => round($result['expenses']['total'], 2),
                    'net_income' => round($result['net_income'], 2),
                    'closing_entry' => $entry?->only(['id', 'entry_number']),
                    'can_close' => ! $entry && $end->toDateString() <= now()->toDateString(),
                    'can_undo' => $entry && $end->toDateString() === $last, // الأحدث فقط
                ];
            });
    }

    public function close(int $year, User $user): JournalEntry
    {
        return $this->documents->atomic(function () use ($year, $user) {
            $periods = $this->lockYear($year, $user);
            [$start, $end] = [Carbon::parse($periods->min('start_date')), Carbon::parse($periods->max('end_date'))];

            if ($this->closingEntry($year) || $start->toDateString() <= (string) FiscalPeriod::closedThrough()) {
                $this->fail("السنة المالية {$year} مقفلة بالفعل");
            }
            if ($end->toDateString() > now()->toDateString()) {
                $this->fail("السنة المالية {$year} لم تنتهِ بعد (آخر يوم {$end->toDateString()})");
            }
            if ($drafts = FiscalPeriod::draftsUntil($end)) {
                $this->fail("لا يمكن الإقفال: يوجد {$drafts} قيد مسودة حتى نهاية السنة. رحّلها أو احذفها أولاً");
            }
            // إقفال السنة الأقدم بعدها كان سيُقفل نفس الأرصدة مرتين
            if ($this->balances($start->copy()->subDay())->contains(fn ($b) => abs((float) $b->net) >= 0.01)) {
                $this->fail('توجد سنة أقدم إيراداتها ومصروفاتها لم تُقفل بعد. أقفل السنوات بالترتيب');
            }

            $balances = $this->balances($end)->concat($this->openings())->groupBy(fn ($b) => "{$b->account_id}-{$b->branch_id}-{$b->cost_center_id}")
                ->map(fn ($group) => (object) ['account_id' => (int) $group[0]->account_id, 'branch_id' => $group[0]->branch_id, 'cost_center_id' => $group[0]->cost_center_id, 'net' => round((float) $group->sum('net'), 2)])
                ->filter(fn ($b) => abs($b->net) >= 0.01)->values();
            if ($balances->isEmpty()) {
                $this->fail("لا توجد إيرادات أو مصروفات لإقفالها في سنة {$year}");
            }

            $retained = $this->retainedEarnings($user->tenant_id);
            $label = "إقفال السنة المالية {$year}";
            // رصيد مدين يُقفل بدائن والعكس، وصافي كل فرع يُرحَّل للأرباح المرحلة بفرعه
            $rows = $balances->map(fn ($b) => [$b->account_id, -$b->net, $b->branch_id, $b->cost_center_id])
                ->concat($balances->groupBy(fn ($b) => (string) $b->branch_id)->map(fn ($g) => [$retained->id, round($g->sum('net'), 2), $g[0]->branch_id, null])->values())
                ->filter(fn ($r) => abs($r[1]) >= 0.01)->values();

            $entry = $this->documents->createEntry([
                'tenant_id' => $user->tenant_id, 'entry_date' => $end->toDateString(), 'description' => $label, 'narration' => 'قيد إقفال الإيرادات والمصروفات في الأرباح المرحلة',
                'reference_type' => FiscalPeriod::YEAR_CLOSE, 'reference_id' => $year, 'entry_type' => 'Closing', 'status' => 'draft', 'created_by' => $user->id,
                'fiscal_period_id' => $periods->sortBy('end_date')->last()->id,
            ], $rows->map(fn ($r, $i) => [
                'account_id' => $r[0], 'description' => $label, 'debit_amount' => max($r[1], 0), 'credit_amount' => max(-$r[1], 0),
                'branch_id' => $r[2], 'cost_center_id' => $r[3], 'line_order' => $i + 1,
            ])->all());
            $this->documents->postEntry($entry->load('lines'), $user->id);

            $periods->filter->isOpen()->each(fn (FiscalPeriod $p) => $p->close($user));
            $this->log($year, 'year_closed', $user, "تم إقفال السنة المالية {$year} بالقيد {$entry->entry_number}");

            return $entry;
        });
    }

    /** إلغاء إقفال آخر سنة مقفلة: عكس قيدها بنفس تاريخه، وفتراتها تبقى مغلقة حتى تُفتح واحدة واحدة. */
    public function undo(int $year, User $user): JournalEntry
    {
        return $this->documents->atomic(function () use ($year, $user) {
            $this->lockYear($year, $user);
            $entry = $this->closingEntry($year) ?? $this->fail("السنة المالية {$year} غير مقفلة");
            if ($entry->entry_date->toDateString() !== FiscalPeriod::closedThrough()) {
                $this->fail('ألغِ إقفال السنة الأحدث أولاً');
            }

            $reversal = $entry->reverse($user->id, "إلغاء إقفال السنة المالية {$year}");
            $reversal->update(['entry_date' => $entry->entry_date, 'entry_type' => 'Closing']);
            $this->documents->postEntry($reversal->load('lines'), $user->id);
            $this->log($year, 'year_reopened', $user, "تم إلغاء إقفال السنة المالية {$year} بالقيد {$reversal->entry_number}");

            return $reversal;
        });
    }

    /** يقفل صفوف فترات السنة فلا يقفلها اثنان معاً. */
    private function lockYear(int $year, User $user): Collection
    {
        if (FinanceBranch::lockedTo($user)) {
            $this->fail('إقفال السنة يشمل كل الفروع، وصلاحيتك على فرعك فقط');
        }
        $periods = FiscalPeriod::where('fiscal_year', $year)->lockForUpdate()->get();

        return $periods->isEmpty() ? $this->fail("لا توجد فترات للسنة المالية {$year}") : $periods;
    }

    private function closingEntry(int $year): ?JournalEntry
    {
        return $this->documents->liveEntries(FiscalPeriod::YEAR_CLOSE, $year)->first();
    }

    /** حسابات النتائج؛ ما أثره «حقوق الملكية» يبقى ضمنها كما في الميزانية. */
    private function resultAccounts(): \Illuminate\Database\Eloquent\Builder
    {
        return ChartOfAccount::query()->whereIn('account_type', ['revenue', 'expenses'])
            ->where(fn ($q) => $q->whereNull('statement_impact')->orWhere('statement_impact', '!=', 'equity_changes'));
    }

    /** أرصدة النتائج من القيود (مدين - دائن) حتى تاريخ، لكل حساب وفرع ومركز تكلفة. */
    private function balances(Carbon $until): Collection
    {
        return JournalEntry::query()->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.status', 'posted')->whereDate('journal_entries.entry_date', '<=', $until->toDateString())
            ->whereIn('l.account_id', $this->resultAccounts()->select('id'))
            ->groupBy('l.account_id', 'l.branch_id', 'l.cost_center_id')
            ->selectRaw('l.account_id, l.branch_id, l.cost_center_id, SUM(l.debit_amount) - SUM(l.credit_amount) as net')->toBase()->get();
    }

    private function openings(): Collection
    {
        return $this->resultAccounts()->where('opening_balance', '!=', 0)->get()->map(fn ($a) => (object) [
            'account_id' => $a->id, 'branch_id' => null, 'cost_center_id' => null, 'net' => ($a->normal_balance === 'Debit' ? 1 : -1) * (float) $a->opening_balance,
        ])->toBase();
    }

    /** حساب الأرباح المرحلة الموجود في دليل الشركة إن وُجد، وإلا ينشئه النظام. */
    private function retainedEarnings(?int $tid): ChartOfAccount
    {
        return ChartOfAccount::where('account_type', 'equity')->where('is_active', true)->whereNull('system_key')
            ->where(fn ($q) => $q->where('account_name', 'like', '%أرباح مرحل%')->orWhere('account_name', 'like', '%أرباح محتجز%')
                ->orWhere('account_name', 'like', '%الأرباح المرحل%')->orWhere('account_name', 'like', '%الأرباح المحتجز%'))->orderBy('account_code')->first()
            ?? $this->documents->systemAccount('retained_earnings', $tid);
    }

    private function log(int $year, string $action, User $user, string $text): void
    {
        AuditLog::log(FiscalPeriod::class, FiscalPeriod::where('fiscal_year', $year)->orderByDesc('end_date')->value('id'), $action, $user->id, null, ['fiscal_year' => $year], $text);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['error' => $message]);
    }
}
