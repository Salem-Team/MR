<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use App\Models\TrainingNomination;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Budget extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const TYPES = [
        'project' => 'مشروع',
        'expense' => 'بند مصروف',
        'stores' => 'المخازن (المشتريات)',
        'sales' => 'المبيعات',
        'salaries' => 'الرواتب',
        'training' => 'التدريب',
    ];

    public const TRAINING_ACCOUNT = '5900';

    public const STATUSES = ['draft' => 'مسودة', 'approved' => 'معتمدة'];

    protected $fillable = ['tenant_id', 'type', 'year', 'quarter', 'project_id', 'account_id', 'amount', 'variance_reason'];

    protected $casts = ['year' => 'integer', 'quarter' => 'integer', 'amount' => 'float', 'approved_at' => 'datetime'];

    protected $attributes = ['status' => 'draft'];

    protected static function booted(): void
    {
        // تعديل المبلغ أو ما يحدد معنى الموازنة يُسقط الاعتماد
        static::updating(function (self $budget) {
            if ($budget->status === 'approved' && $budget->isDirty(['amount', 'type', 'year', 'quarter', 'project_id', 'account_id'])) {
                $budget->forceFill(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
            }
        });
    }

    /** اسم الموازنة في سلة المحذوفات. */
    public function getLabelAttribute(): string
    {
        return implode(' — ', array_filter([self::TYPES[$this->type] ?? $this->type, $this->project?->name, $this->account?->account_name, $this->year.($this->quarter ? " ربع {$this->quarter}" : '')]));
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /** الفعلي من بنود القيود المرحّلة خلال فترة الموازنة. المبيعات: دائن − مدين، وغيرها: مدين − دائن. */
    public function actual(?int $branchId = null): float
    {
        $net = (float) $this->actualQuery($branchId)->toBase()->selectRaw('COALESCE(SUM(l.debit_amount - l.credit_amount), 0) as net')->value('net');

        return round($this->type === 'sales' ? -$net : $net, 2);
    }

    /** موازنات التدريب المعتمدة التي تغطي التاريخ: السنوية وربع السنة معاً. */
    public function scopeTrainingFor(\Illuminate\Database\Eloquent\Builder $query, \DateTimeInterface $date): void
    {
        $date = Carbon::instance($date);
        $query->where('type', 'training')->where('status', 'approved')->where('year', $date->year)
            ->where(fn ($q) => $q->whereNull('quarter')->orWhere('quarter', $date->quarter));
    }

    /** المتبقي من موازنة التدريب = المبلغ − الفعلي − مصروفات الترشيحات المعتمدة التي لم تصل الدفاتر بعد. */
    public function remaining(): float
    {
        [$start, $end] = $this->range();
        $held = (float) Expense::query()->whereIn('status', ['draft', 'pending'])
            ->whereIn('id', TrainingNomination::query()->whereNotNull('expense_id')->select('expense_id'))
            ->whereDate('expense_date', '>=', $start)->whereDate('expense_date', '<=', $end)
            ->sum(DB::raw('amount * exchange_rate'));

        return round($this->amount - $this->actual() - $held, 2);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(): array
    {
        $start = Carbon::create($this->year, $this->quarter ? $this->quarter * 3 - 2 : 1, 1);

        return [$start, $start->copy()->addMonths($this->quarter ? 3 : 12)->subDay()];
    }

    /** البنود المكوِّنة للفعلي (نفس استعلام actual فيتطابق المجموع). */
    public function actualLines(?int $branchId = null): \Illuminate\Support\Collection
    {
        return $this->actualQuery($branchId)
            ->select(['journal_entries.id as entry_id', 'journal_entries.entry_number', 'journal_entries.entry_date', 'a.account_code', 'a.account_name'])
            ->selectRaw('COALESCE(l.description, journal_entries.description) as line_description')
            ->selectRaw('l.debit_amount - l.credit_amount as net')
            // القيد العكسي يشير لمستند القيد الأصلي
            ->selectRaw('COALESCE(o.reference_type, journal_entries.reference_type) as source_type')
            ->selectRaw('COALESCE(o.reference_id, journal_entries.reference_id) as source_id')
            ->orderBy('journal_entries.entry_date')->orderBy('l.id')
            ->toBase()->get()
            ->each(fn ($row) => $row->net = round($this->type === 'sales' ? -$row->net : $row->net, 2));
    }

    private function actualQuery(?int $branchId = null): \Illuminate\Database\Eloquent\Builder
    {
        [$start, $end] = $this->range();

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
            'training' => $query->where('a.account_type', 'expenses')->where('a.account_code', 'like', self::TRAINING_ACCOUNT.'%'),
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
        } elseif ($branchId) {
            // موازنة المشروع فرعها من مشروعها، وغيرها يُحصر فعليها ببنود الفرع
            $query->where('l.branch_id', $branchId);
        }

        return $query;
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
