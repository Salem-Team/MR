<?php

namespace App\Services\Finance;

use App\Models\ClientMaterialReturn;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\ProgressClaim;
use App\Models\Finance\SupplierInvoice;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplyOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * قيود الموردين والمخزون: استلام (مخزون/موردين)، مرتجع مورد، دفعة مورد، صرف لمشروع (تكلفة مشروع/مخزون).
 * أي حساب ناقص يرمي استثناءً بالعربية فيتراجع الإجراء كله بدل أن يمر بلا قيد.
 */
class InventoryPostingService extends AutoPostingService
{
    private const RETURN = 'supplier_return';

    private const PAYMENT = 'supplier_payment';

    private const ISSUE = 'stock_issue';

    private const ISSUE_RETURN = 'stock_issue_return';

    private const RECEIPT = 'stock_receipt';

    private const ADJUSTMENT = 'stock_adjustment';

    protected function account(?int $tid, string $type, string $code, string $label): ChartOfAccount
    {
        return $this->firstMatchingChartAccount(
            fn (Builder $q) => $q->where('account_type', $type)->where('account_code', 'like', $code.'%'), $tid
        ) ?? throw new \InvalidArgumentException("يجب إعداد حساب {$label} ({$code}) في دليل الحسابات");
    }

    private function inventory(?int $tid): ChartOfAccount
    {
        return $this->account($tid, 'assets', '1400', 'المخزون');
    }

    public function payable(?int $tid): ChartOfAccount
    {
        return $this->account($tid, 'liabilities', '2100', 'الموردين / الذمم الدائنة');
    }

    /** يُنشئ القيد ويرحّله؛ الصفر لا يُرحَّل. */
    protected function book(array $data, array $lines, ?int $center = null): ?JournalEntry
    {
        $data += ['entry_date' => now(), 'entry_type' => 'Adjustment', 'status' => 'draft', 'created_by' => auth()->id() ?? 1];
        $entry = $this->createEntry($data, $lines, $center);
        if (! $entry->fiscal_period_id) { // بدون فترة لا تُحدَّث الأرصدة (كان يسقط 500)
            throw new \InvalidArgumentException('لا توجد فترة محاسبية تغطي تاريخ القيد');
        }
        $this->postEntry($entry, (int) $data['created_by']);

        return $entry;
    }

    protected function reverseLive(string $type, int $id, bool $edit = false): void
    {
        $this->liveEntries($type, $id)->each(fn ($e) => $this->reversePosted($e, auth()->id() ?? 1, onOriginalDate: $edit));
    }

    /** قيمة الصنف بسعر الشراء (صفر إن لم يُسجَّل سعر: لا قيد لما لا قيمة له). */
    public function value(?InventoryItem $item, int $qty): float
    {
        return round(abs($qty) * (float) $item?->purchase_price, 2);
    }

    /** استلام أمر توريد: Dr مخزون / Cr موردين (المورد على سطر الذمة). مرة واحدة لكل أمر. */
    public function postReceipt(SupplyOrder $order, float $amount): ?JournalEntry
    {
        if ($amount <= 0 || $this->liveEntries(SupplyOrder::class, $order->id)->isNotEmpty()) {
            return null;
        }
        $tid = $this->tenantIdFromModel($order);
        $inventory = $this->inventory($tid);
        $payable = $this->payable($tid);

        return $this->book([
            'tenant_id' => $order->tenant_id, 'entry_date' => $order->received_at ?? now(),
            'description' => 'استلام أمر التوريد '.$order->number, 'narration' => 'قيد تلقائي من استلام أمر توريد',
            'reference_type' => SupplyOrder::class, 'reference_id' => $order->id,
        ], [
            ['account_id' => $inventory->id, 'description' => 'مخزون - '.$order->number, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $payable->id, 'description' => 'مورد - '.$order->number, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2, 'supplier_id' => $order->supplier_id],
        ]);
    }

    /** استلام يدوي من مورد: Dr مخزون / Cr موردين. */
    public function postManualReceipt(StockMovement $movement, InventoryItem $item, int $supplierId, float $unitPrice): ?JournalEntry
    {
        $amount = round((int) $movement->quantity * $unitPrice, 2);
        if ($amount <= 0) {
            return null;
        }
        $tid = $movement->tenant_id;
        $label = "استلام مخزون {$item->name}";

        return $this->book([
            'tenant_id' => $tid, 'description' => $label, 'narration' => 'قيد تلقائي من استلام مخزون يدوي',
            'reference_type' => self::RECEIPT, 'reference_id' => $movement->id,
        ], [
            ['account_id' => $this->inventory($tid)->id, 'description' => $label, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $this->payable($tid)->id, 'description' => $label, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2, 'supplier_id' => $supplierId],
        ]);
    }

    public function reverseManualReceipt(StockMovement $movement): void
    {
        $this->reverseLive(self::RECEIPT, $movement->id);
    }

    /** تسوية/تالف/إدخال بدون مورد: الزيادة Dr مخزون / Cr فروقات (5600)، والنقص العكس، بسعر الصنف. */
    public function postAdjustment(StockMovement $movement, InventoryItem $item): void
    {
        $qty = (int) $movement->quantity;
        $amount = $this->value($item, $qty);
        if ($amount <= 0) {
            if ($qty < 0) {
                $this->warnNoCost($item);
            }

            return;
        }
        $tid = $movement->tenant_id;

        LedgerGuard::run(function () use ($movement, $item, $qty, $amount, $tid) {
            $stock = $this->inventory($tid);
            $variance = $this->accountOrCreate($tid, 'expenses', '5600', 'فروقات الجرد');
            $this->postPair([
                'tenant_id' => $tid, 'entry_date' => now(), 'reference_type' => self::ADJUSTMENT, 'reference_id' => $movement->id,
                'description' => "تسوية مخزون {$item->name}", 'narration' => 'قيد تلقائي من حركة مخزون',
            ], $qty > 0 ? $stock : $variance, $qty > 0 ? $variance : $stock, $amount,
                // تالف على العميل: الحركة تحمل مشروعه فيدخل تكلفته
                CostCenter::idForProject($movement->project_id) ?? $movement->cost_center_id);
        }, $tid);
    }

    /** صنف بلا سعر: الخصم يتم بلا قيد ولا تكلفة على المشروع، فننبه المستخدم. */
    private function warnNoCost(InventoryItem $item): void
    {
        session()->flash('warning', "تم الخصم بدون تكلفة: الصنف «{$item->name}» ليس له سعر شراء، فلم يُسجل قيد ولم تُحمَّل تكلفة على المشروع. سجّل سعر الصنف.");
    }

    public function reverseAdjustment(StockMovement $movement): void
    {
        $this->reverseLive(self::ADJUSTMENT, $movement->id);
    }

    /** مرتجع للمورد بنسبة من المستلم: Dr موردين / Cr مخزون، وبحد أقصى المتبقي من قيد الاستلام. */
    public function returnToSupplier(SupplyOrder $order, float $ratio): JournalEntry
    {
        $receipt = $this->liveEntries(SupplyOrder::class, $order->id)->first()
            ?? throw new \Exception('لا يوجد قيد استلام لأمر التوريد هذا');
        $returned = (float) $this->liveEntries(self::RETURN, $order->id)->sum('total_debit');
        $amount = round((float) $receipt->total_debit * $ratio, 2);
        if ($ratio <= 0 || $amount <= 0 || $amount > round((float) $receipt->total_debit - $returned, 2)) {
            throw new \Exception('قيمة المرتجع أكبر من المتبقي من المستلم');
        }
        $tid = $this->tenantIdFromModel($order);

        return $this->book([
            'tenant_id' => $order->tenant_id, 'description' => 'مرتجع مورد - '.$order->number, 'narration' => 'قيد تلقائي من مرتجع مورد',
            'reference_type' => self::RETURN, 'reference_id' => $order->id,
        ], [
            ['account_id' => $this->payable($tid)->id, 'description' => 'مرتجع مورد - '.$order->number, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1, 'supplier_id' => $order->supplier_id],
            ['account_id' => $this->inventory($tid)->id, 'description' => 'مخزون - مرتجع '.$order->number, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
        ]);
    }

    /** دفعة مورد: Dr موردين / Cr بنك (إن حُدد حساب بنكي) أو النقدية. التعديل والحذف يعكسان القيد القديم. */
    public function syncSupplierPayment(SupplierPayment $payment, bool $gone = false): void
    {
        $live = $this->liveEntries(self::PAYMENT, $payment->id);
        $amount = (float) $payment->amount;
        $same = ! $gone && $live->count() === 1 && abs((float) $live->first()->total_debit - $amount) < 0.01 && ! $payment->wasChanged(['payment_method', 'bank_account_id', 'project_id', 'cost_center_id']);
        if ($same) {
            return;
        }
        $live->each(fn ($e) => $this->reversePosted($e, auth()->id() ?? 1, onOriginalDate: ! $gone && $amount > 0));
        if ($gone || $amount <= 0) {
            return;
        }

        $tid = $this->tenantIdFromModel($payment);
        // النقدي من خزينة بعينها، أو من النقدية الرئيسية
        $bank = $payment->bankAccount;
        $cash = $payment->payment_method !== 'cash' || $bank?->kind === 'cash' ? $bank?->account_id : null;
        $cash ??= $this->resolveDefaultCashAccount($tid)?->id ?? throw new \Exception('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
        $name = Supplier::withTrashed()->whereKey($payment->supplier_id)->value('name');

        $this->book([
            'tenant_id' => $payment->tenant_id, 'entry_date' => $payment->payment_date, 'created_by' => $payment->created_by ?? auth()->id() ?? 1,
            'description' => 'دفعة مورد - '.$name, 'narration' => 'قيد تلقائي من دفعة مورد',
            'reference_type' => self::PAYMENT, 'reference_id' => $payment->id,
        ], [
            ['account_id' => $this->payable($tid)->id, 'description' => 'سداد مورد - '.$name, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1, 'supplier_id' => $payment->supplier_id],
            ['account_id' => $cash, 'description' => 'دفعة مورد - '.$name, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
        ], $this->costCenterFor($payment));
    }

    /** صرف مخزون لعميل/مشروع: Dr تكلفة مشروع (بمركزه) / Cr مخزون بسعر الشراء. */
    public function postIssue(StockMovement $movement, InventoryItem $item): ?JournalEntry
    {
        return $this->bookIssue(self::ISSUE, $movement->id, $item, (int) $movement->quantity, $movement->client_id, true, "صرف مخزون {$item->name}", $movement->tenant_id, $movement->project_id, $movement->cost_center_id);
    }

    public function reverseIssue(StockMovement $movement): void
    {
        $this->reverseLive(self::ISSUE, $movement->id);
    }

    /** مرتجع عميل إلى المخزن يعكس التكلفة: Dr مخزون / Cr تكلفة المشروع. */
    public function postIssueReturn(ClientMaterialReturn $return, InventoryItem $item, int $qty, ?int $projectId = null): ?JournalEntry
    {
        return $this->bookIssue(self::ISSUE_RETURN, $return->id, $item, $qty, $return->client_id, false, "مرتجع خامة {$item->name}", $return->tenant_id, $projectId ?? $return->project_id,
            // نفس مركز آخر صرف لهذا العميل من الصنف، حتى يُخصم المرتجع من حيث حُمّل
            // صرف المشاريع مركزه من مشروعه، فلا يُخمَّن منه مشروع لمرتجع بلا مشروع
            StockMovement::notReversed()->where('type', StockMovement::TYPE_OUT)->where('client_id', $return->client_id)->whereNull('project_id')
                ->whereIn('item_id', $item->sameProduct()->select('id'))->latest('id')->value('cost_center_id'));
    }

    public function reverseIssueReturn(ClientMaterialReturn $return): void
    {
        $this->reverseLive(self::ISSUE_RETURN, $return->id);
    }

    private function bookIssue(string $type, int $id, InventoryItem $item, int $qty, ?int $clientId, bool $out, string $label, ?int $tenantId, ?int $projectId = null, ?int $centerId = null): ?JournalEntry
    {
        $amount = $this->value($item, $qty);
        if ($out && $amount <= 0) {
            $this->warnNoCost($item);
        }
        if ($amount <= 0 || $this->liveEntries($type, $id)->isNotEmpty()) {
            return null;
        }
        $cost = $this->account($tenantId, 'expenses', '5400', 'تكلفة مواد المشاريع');
        $stock = $this->inventory($tenantId);
        // المشروع أولاً، ثم المركز المختار، ثم مشروع العميل الوحيد
        $center = CostCenter::idForProject($projectId) ?? $centerId ?? CostCenter::idForClient($clientId);
        $lines = [
            ['account_id' => $cost->id, 'description' => $label, 'debit_amount' => $out ? $amount : 0, 'credit_amount' => $out ? 0 : $amount, 'line_order' => 1, 'cost_center_id' => $center],
            ['account_id' => $stock->id, 'description' => $label, 'debit_amount' => $out ? 0 : $amount, 'credit_amount' => $out ? $amount : 0, 'line_order' => 2],
        ];

        return $this->book(['tenant_id' => $tenantId, 'description' => $label, 'narration' => 'قيد تلقائي من حركة مخزون', 'reference_type' => $type, 'reference_id' => $id], $lines);
    }

    /**
     * تكلفة حركات خامات المشروع من قيودها المرحّلة بسعر وقت الصرف (الصرف موجب والمرتجع سالب).
     * حركة لم يُرحَّل لها قيد قط لا تظهر في النتيجة.
     *
     * @return array<int, float>
     */
    public function postedCosts(\Illuminate\Support\Collection $movements): array
    {
        [$returns, $issues] = $movements->partition(fn (StockMovement $m) => $m->reference_type === ClientMaterialReturn::class);
        $entries = JournalEntry::query()->where('status', 'posted')->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereIn('reference_type', [self::ISSUE, self::ADJUSTMENT])->whereIn('reference_id', $issues->pluck('id')))
            ->orWhere(fn ($w) => $w->where('reference_type', self::ISSUE_RETURN)->whereIn('reference_id', $returns->pluck('reference_id'))))
            ->get(['id', 'reference_type', 'reference_id', 'total_debit']);
        $reversed = JournalEntry::query()->where('reference_type', 'journal_entry_reversal')->where('status', 'posted')
            ->whereIn('reference_id', $entries->pluck('id'))->pluck('reference_id')->flip();
        $live = fn (\Illuminate\Support\Collection $group) => round((float) $group->reject(fn ($e) => $reversed->has($e->id))->sum('total_debit'), 2);
        [$returned, $out] = $entries->partition(fn ($e) => $e->reference_type === self::ISSUE_RETURN);

        $costs = $out->groupBy('reference_id')->map($live)->all();
        $returned = $returned->groupBy('reference_id')->map($live);
        foreach ($returns->groupBy('reference_id') as $returnId => $rows) {
            if (! $returned->has($returnId)) {
                continue;
            }
            // تعديل المرتجع يعكس قيده: القائم يخص آخر حركة دخول، وما قبلها صافيه صفر
            $latest = $rows->where('quantity', '>', 0)->max('id');
            foreach ($rows as $m) {
                $costs[$m->id] = $m->id === $latest ? -$returned[$returnId] : 0.0;
            }
        }

        return $costs;
    }

    /** أرصدة الموردين المستحقة (دائن − مدين) من القيود المرحّلة حتى تاريخ معين. */
    public function supplierBalances(?Carbon $date = null): array
    {
        $balances = [];
        foreach ($this->payableLines($date ?? now()) as $line) {
            $balances[(int) $line->supplier_id] = ($balances[(int) $line->supplier_id] ?? 0) + (float) $line->credit_amount - (float) $line->debit_amount;
        }

        return $balances;
    }

    /** بنود حساب الموردين المرحّلة حتى التاريخ، بترتيبها ودون ما عُكس. */
    public function payableLines(\Carbon\CarbonInterface $date, ?int $branchId = null): \Illuminate\Support\Collection
    {
        $account = $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', 'liabilities')->where('account_code', 'like', '2100%'));
        if (! $account) {
            return collect();
        }

        $lines = JournalEntry::query()->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->where('l.account_id', $account->id)->where('journal_entries.status', 'posted')
            ->where('journal_entries.entry_date', '<=', $date->copy()->endOfDay()->toDateTimeString())
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->orderBy('journal_entries.entry_date')->orderBy('l.id')->toBase()
            ->get(['l.supplier_id', 'l.description', 'l.debit_amount', 'l.credit_amount', 'l.journal_entry_id', 'journal_entries.entry_number', 'journal_entries.entry_date', 'journal_entries.reference_type', 'journal_entries.reference_id'])
            ->each(function ($l) {
                $l->entry_date = substr((string) $l->entry_date, 0, 10);
            });

        // القيد وعكسه صافيهما صفر: يخرجان معاً حتى لا يأكل العكس أقدم ذمة غير المعكوسة
        $entryIds = $lines->pluck('journal_entry_id')->flip();
        $reversals = $lines->filter(fn ($l) => $l->reference_type === 'journal_entry_reversal' && $entryIds->has($l->reference_id));
        $cancelled = $reversals->pluck('journal_entry_id')->merge($reversals->pluck('reference_id'))->flip();

        return $lines->reject(fn ($l) => $cancelled->has($l->journal_entry_id));
    }

    /** مواعيد السداد المتفق عليها: [نوع المستند => [رقمه => تاريخ الاستحقاق]]؛ غيرها يستحق بتاريخ قيده. */
    private function dueDates(): array
    {
        return [
            'supplier_invoice' => SupplierInvoice::pluck('due_date', 'id'),
            SupplyOrder::class => SupplierInvoice::whereNotNull('supply_order_id')->pluck('due_date', 'supply_order_id'),
            'progress_claim' => ProgressClaim::where('direction', 'subcontractor')->whereNotNull('due_date')->pluck('due_date', 'id'),
        ];
    }

    /** أعمار الذمم الدائنة: دفعات المورد (المدين) تُسدَّد من أقدم القيود الدائنة، والباقي يُوزَّع بحسب التأخر عن الاستحقاق. */
    public function payableAging(\Carbon\CarbonInterface $date, ?int $branchId = null): array
    {
        $names = Supplier::withTrashed()->pluck('name', 'id');
        $dueDates = $this->dueDates();
        $rows = [];
        $totals = ['current' => 0, '31_60' => 0, '61_90' => 0, 'over_90' => 0];

        foreach ($this->payableLines($date, $branchId)->groupBy(fn ($l) => (int) $l->supplier_id) as $supplierId => $lines) {
            $paid = (float) $lines->sum('debit_amount');
            foreach ($lines->where('credit_amount', '>', 0) as $line) {
                $total = (float) $line->credit_amount;
                $applied = min($paid, $total);
                $paid -= $applied;
                $remaining = round($total - $applied, 2);
                if ($remaining <= 0) {
                    continue;
                }
                $due = Carbon::parse($dueDates[$line->reference_type][$line->reference_id] ?? $line->entry_date);
                // round: يوم بداية التوقيت الصيفي 23 ساعة، فالقص كان يُنقص يوماً
                $age = (int) round($due->copy()->startOfDay()->diffInDays($date->copy()->startOfDay()));
                $bucket = $age > 90 ? 'over_90' : ($age > 60 ? '61_90' : ($age > 30 ? '31_60' : 'current'));
                $rows[] = [
                    'invoice_number' => $line->entry_number, 'vendor_name' => $names[$supplierId] ?? 'بدون مورد',
                    'supplier_id' => $supplierId ?: null, 'invoice_date' => $line->entry_date,
                    'due_date' => $due->toDateString(), 'total' => $total, 'paid' => $applied,
                    'reference_type' => $line->reference_type, 'reference_id' => $line->reference_id,
                    'remaining' => $remaining, 'days_past_due' => $age, 'age_category' => $bucket,
                ];
                $totals[$bucket] += $remaining;
            }
        }

        return ['date' => $date->toDateString(), 'invoices' => $rows, 'totals' => $totals, 'grand_total' => array_sum($totals)];
    }
}
