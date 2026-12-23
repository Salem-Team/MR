<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Budget extends Model
{
    use BelongsToTenant;

    public const TYPES = [
        'project' => 'مشروع',
        'expense' => 'بند مصروف',
        'stores' => 'المخازن (المشتريات)',
        'sales' => 'المبيعات',
        'salaries' => 'الرواتب',
    ];

    protected $fillable = ['tenant_id', 'type', 'year', 'quarter', 'project_id', 'account_id', 'amount', 'variance_reason'];

    protected $casts = ['year' => 'integer', 'quarter' => 'integer', 'amount' => 'float'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /** الفعلي من بنود القيود المرحّلة خلال فترة الموازنة. المبيعات: دائن − مدين، وغيرها: مدين − دائن. */
    public function actual(): float
    {
        $start = Carbon::create($this->year, $this->quarter ? $this->quarter * 3 - 2 : 1, 1);
        $end = $start->copy()->addMonths($this->quarter ? 3 : 12)->subDay();

        $query = JournalEntry::query()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            // القيد العكسي يأخذ مرجع القيد الأصلي
            ->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'journal_entries.reference_id')
                ->where('journal_entries.reference_type', '=', 'journal_entry_reversal'))
            ->where('journal_entries.status', 'posted')
            ->where(fn ($q) => $q->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'))
            ->whereDate('journal_entries.entry_date', '>=', $start)
            ->whereDate('journal_entries.entry_date', '<=', $end);

        match ($this->type) {
            'sales' => $query->where('a.account_type', 'revenue'),
            'salaries' => $query->where('a.account_type', 'expenses')->where('a.account_code', 'like', '5100%'),
            // المشتريات: حركة حساب المخزون بدون الصرف للمشاريع ومرتجعه
            'stores' => $query->where('a.account_code', 'like', '1400%')
                ->whereRaw("COALESCE(o.reference_type, journal_entries.reference_type, '') NOT IN ('stock_issue', 'stock_issue_return')"),
            default => $query->where('a.account_type', 'expenses'),
        };

        if ($this->account_id) {
            $query->whereIn('l.account_id', $this->accountWithChildren());
        }
        if ($this->project_id) {
            // مشروع بلا مركز تكلفة = لا فعلي (صفر)، لا كل الحسابات
            $query->where('l.cost_center_id', CostCenter::idForProject($this->project_id) ?? 0);
        }

        $net = (float) $query->toBase()->selectRaw('COALESCE(SUM(l.debit_amount - l.credit_amount), 0) as net')->value('net');

        return round($this->type === 'sales' ? -$net : $net, 2);
    }

    /** @return array<int, int> */
    private function accountWithChildren(): array
    {
        $ids = $level = [$this->account_id];
        while ($level = ChartOfAccount::query()->whereIn('parent_account_id', $level)->whereNotIn('id', $ids)->pluck('id')->all()) {
            $ids = array_merge($ids, $level);
        }

        return $ids;
    }
}
