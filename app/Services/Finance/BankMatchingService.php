<?php

namespace App\Services\Finance;

use App\Models\Finance\BankAccount;
use App\Models\Finance\BankStatementLine;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Reconciliation;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** مطابقة سطور كشف البنك مع حركات حساب البنك في القيود المرحّلة. */
class BankMatchingService
{
    private const WINDOW_DAYS = 3;

    public function accountId(Reconciliation $reconciliation): ?int
    {
        return $reconciliation->reconciliation_type === 'Bank' && $reconciliation->entity_id
            ? BankAccount::whereKey($reconciliation->entity_id)->value('account_id')
            : null;
    }

    public function lines(Reconciliation $reconciliation): Collection
    {
        return BankStatementLine::where('reconciliation_id', $reconciliation->id)
            ->with('movement.journalEntry')
            ->orderBy('line_date')->orderBy('id')
            ->get();
    }

    /**
     * حركات دفترية غير مطابقة في فترة الكشف: من أول سطر (مع سماحية) حتى تاريخ التسوية.
     *
     * @return Collection<int, array{id:int,date:string,entry_number:?string,description:?string,amount:float}>
     */
    public function unmatchedMovements(Reconciliation $reconciliation): Collection
    {
        $accountId = $this->accountId($reconciliation);
        $first = BankStatementLine::where('reconciliation_id', $reconciliation->id)->min('line_date');
        if (! $accountId || ! $first) {
            return collect();
        }
        $from = Carbon::parse($first)->subDays(self::WINDOW_DAYS)->toDateString();
        $to = $reconciliation->reconciliation_date->toDateString();

        return JournalEntryLine::where('account_id', $accountId)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')
                ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))
            ->whereNotIn('id', BankStatementLine::whereNotNull('journal_entry_line_id')->select('journal_entry_line_id'))
            ->with('journalEntry')
            ->get()
            ->map(fn (JournalEntryLine $line) => [
                'id' => $line->id,
                'date' => $line->journalEntry->entry_date->toDateString(),
                'entry_number' => $line->journalEntry->entry_number,
                'description' => $line->description ?: $line->journalEntry->description,
                'amount' => round((float) $line->debit_amount - (float) $line->credit_amount, 2),
            ])
            ->sortBy('date')->values();
    }

    /** نفس المبلغ وأقرب تاريخ ضمن السماحية. */
    public function autoMatch(Reconciliation $reconciliation): int
    {
        $movements = $this->unmatchedMovements($reconciliation)->keyBy('id');
        $matched = 0;
        foreach ($this->lines($reconciliation)->whereNull('journal_entry_line_id') as $line) {
            $days = fn (array $m) => abs($line->line_date->diffInDays($m['date']));
            $best = $movements
                ->filter(fn (array $m) => abs($m['amount'] - (float) $line->amount) < 0.005 && $days($m) <= self::WINDOW_DAYS)
                ->sortBy($days)
                ->first();
            if ($best) {
                $line->update(['journal_entry_line_id' => $best['id']]);
                $movements->forget($best['id']);
                $matched++;
            }
        }

        return $matched;
    }
}
