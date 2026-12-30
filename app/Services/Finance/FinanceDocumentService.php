<?php

namespace App\Services\Finance;

use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\Budget;
use App\Models\Finance\CashTransfer;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Liability;
use App\Models\Finance\LiabilityPayment;
use App\Models\Finance\Payment;
use App\Models\Finance\ProgressClaim;
use App\Models\Finance\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SupplyOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** قيود المستخلصات وفواتير الموردين والالتزامات والخزينة والشيكات والمستندات البنكية. */
class FinanceDocumentService extends InventoryPostingService
{
    /** حسابات ينشئها النظام عند أول استخدام: المفتاح => [الكود المقترح، النوع، الاسم]. */
    private const ACCOUNTS = [
        'client_retention' => ['1250', 'assets', 'محتجز ضمان أعمال لدى العملاء'],
        'withholding_asset' => ['1260', 'assets', 'ضريبة خصم وإضافة لدى الغير'],
        'vat_input' => ['1270', 'assets', 'ضريبة قيمة مضافة على المشتريات'],
        'guarantee_cover' => ['1700', 'assets', 'غطاء خطابات الضمان والاعتمادات'],
        'vat_output' => ['2210', 'liabilities', 'ضريبة قيمة مضافة مستحقة'],
        'withholding_payable' => ['2220', 'liabilities', 'ضريبة خصم وإضافة مستحقة'],
        'client_advances' => ['2300', 'liabilities', 'دفعات مقدمة من العملاء'],
        'subcontractor_retention' => ['2350', 'liabilities', 'محتجز ضمان أعمال المقاولين'],
        'bank_loans' => ['2500', 'liabilities', 'قروض وتسهيلات بنكية'],
        'retained_earnings' => ['3200', 'equity', 'أرباح مرحلة'],
        'subcontractor_cost' => ['5700', 'expenses', 'تكلفة مقاولي الباطن'],
        'bank_charges' => ['5800', 'expenses', 'عمولات ومصروفات بنكية'],
        'employer_insurance' => ['5800', 'expenses', 'حصة صاحب العمل في التأمينات'],
        'fx_difference' => ['5860', 'expenses', 'فروق أسعار العملات (أرباح وخسائر)'],
        'guarantee_loss' => ['5850', 'expenses', 'خسائر تسييل خطابات ضمان'],
    ];

    /** كل العملية وقيودها وحدة واحدة، وأخطاء القيود (حساب ناقص، فترة مغلقة) ترجع للمستخدم كرسالة. */
    public function atomic(\Closure $work): mixed
    {
        try {
            return DB::transaction($work);
        } catch (\Exception $e) {
            if (in_array($e::class, [\Exception::class, \InvalidArgumentException::class], true)) {
                throw ValidationException::withMessages(['error' => $e->getMessage()]);
            }
            throw $e;
        }
    }

    public function systemAccount(string $key, ?int $tid): ChartOfAccount
    {
        [$code, $type, $name] = self::ACCOUNTS[$key];

        return ChartOfAccount::query()->where('system_key', $key)
            ->when($tid, fn ($q) => $q->where(fn ($w) => $w->where('tenant_id', $tid)->orWhereNull('tenant_id')))->first()
            ?? $this->openAccount($tid, $code, $type, $name, $key);
    }

    /** حساب جديد بأول كود متاح ابتداءً من المقترح. */
    public function openAccount(?int $tid, string $code, string $type, string $name, ?string $key = null): ChartOfAccount
    {
        while (ChartOfAccount::withoutGlobalScopes()->where('account_code', $code)->exists()) {
            $code = (string) ((int) $code + 1);
        }

        return ChartOfAccount::forceCreate([
            'tenant_id' => $tid, 'account_code' => $code, 'account_name' => $name, 'account_type' => $type, 'system_key' => $key,
            'normal_balance' => in_array($type, ['assets', 'expenses'], true) ? 'Debit' : 'Credit',
            'is_active' => true, 'opening_balance' => 0, 'current_balance' => 0,
        ]);
    }

    /**
     * قيد من سطور [الحساب، المبلغ، المورد]: الموجب مدين والسالب دائن، والصفر يُسقط.
     *
     * @param  array<int, array{0: ChartOfAccount, 1: float, 2?: ?int}>  $lines
     */
    private function entry(string $type, int $id, ?int $tid, mixed $date, string $label, array $lines, ?int $projectId = null, ?int $costCenterId = null): void
    {
        $rows = [];
        foreach ($lines as $line) {
            $amount = round($line[1], 2);
            if (abs($amount) >= 0.01) {
                $rows[] = [
                    'account_id' => $line[0]->id, 'description' => $label, 'supplier_id' => $line[2] ?? null,
                    'debit_amount' => max($amount, 0), 'credit_amount' => max(-$amount, 0), 'line_order' => count($rows) + 1,
                ];
            }
        }
        if ($rows) {
            $this->book([
                'tenant_id' => $tid, 'entry_date' => $date, 'description' => $label, 'narration' => 'قيد تلقائي',
                'reference_type' => $type, 'reference_id' => $id,
            ], $rows, $costCenterId ?? CostCenter::idForProject($projectId));
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['error' => $message]);
    }

    // ─── المستخلصات ───────────────────────────────────────────────

    /** الدفعات المقدمة المسجلة للطرف مطروحاً منها ما استُرد في مستخلصات معتمدة. */
    public function advanceAvailable(string $direction, ?int $partyId): float
    {
        $paid = $direction === 'client'
            ? Payment::where('client_id', $partyId)->where('is_advance', true)->whereNull('invoice_id')->where('status', 'completed')->sum(DB::raw('amount * exchange_rate'))
            : SupplierPayment::where('supplier_id', $partyId)->where('is_advance', true)->sum('amount');
        $recovered = ProgressClaim::where('direction', $direction)->where('status', 'approved')
            ->where($direction === 'client' ? 'client_id' : 'supplier_id', $partyId)->sum('advance_deduction');

        return round((float) $paid - (float) $recovered, 2);
    }

    public function approveClaim(ProgressClaim $claim, int $userId): void
    {
        $this->atomic(function () use ($claim, $userId) {
            $claim = ProgressClaim::lockForUpdate()->findOrFail($claim->id);
            if ($claim->status !== 'submitted') {
                $this->fail('لا يُعتمد إلا مستخلص مقدم للاعتماد');
            }
            if (ProgressClaim::series($claim->direction, $claim->project_id, $claim->supplier_id)->where('id', '<', $claim->id)->where('status', '!=', 'approved')->exists()) {
                $this->fail('اعتمد المستخلص الأقدم في نفس المشروع أولاً');
            }
            if ($claim->net < 0) {
                $this->fail('الخصومات أكبر من قيمة المستخلص');
            }
            $client = $claim->direction === 'client';
            $available = $this->advanceAvailable($claim->direction, $client ? $claim->client_id : $claim->supplier_id);
            if ($claim->advance_deduction > $available + 0.005) {
                $this->fail("خصم الدفعة المقدمة أكبر من المتاح ({$available}). سجّل الدفعة المقدمة أولاً وعلّمها «دفعة مقدمة»");
            }
            $claim->forceFill(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now()])->save();
            $client ? $this->postClientClaim($claim) : $this->postSubcontractorClaim($claim);
        });
    }

    /** الصافي فاتورة عادية (تحصيل وأعمار وكشف حساب)، وهذا القيد يكمل الإيراد إلى إجمالي الأعمال. */
    private function postClientClaim(ProgressClaim $c): void
    {
        $tid = $c->tenant_id;
        $revenue = $this->account($tid, 'revenue', '4100', 'الإيرادات');
        $this->claimInvoice($c, $c->net, $c->claim_date, $c->due_date, 'مستخلص '.$c->number, $c->tax_amount);
        $deducted = $c->retention_amount + $c->withholding_amount + $c->advance_deduction;
        $this->entry('progress_claim', $c->id, $tid, $c->claim_date, 'استقطاعات وضريبة مستخلص '.$c->number, [
            ...($c->retention_amount ? [[$this->systemAccount('client_retention', $tid), $c->retention_amount]] : []),
            ...($c->withholding_amount ? [[$this->systemAccount('withholding_asset', $tid), $c->withholding_amount]] : []),
            ...($c->advance_deduction ? [[$this->systemAccount('client_advances', $tid), $c->advance_deduction]] : []),
            ...($c->tax_amount ? [[$this->systemAccount('vat_output', $tid), -$c->tax_amount]] : []),
            [$revenue, $c->tax_amount - $deducted],
        ], $c->project_id);
    }

    /** المقدم للمقاول مدين على حسابه من يوم دفعه، فلا يُخصم من الذمة مرة ثانية هنا. */
    private function postSubcontractorClaim(ProgressClaim $c): void
    {
        $tid = $c->tenant_id;
        $payable = $this->payable($tid);
        $this->entry('progress_claim', $c->id, $tid, $c->claim_date, 'مستخلص مقاول '.$c->number, [
            [$this->systemAccount('subcontractor_cost', $tid), $c->gross - $c->other_deductions],
            ...($c->tax_amount ? [[$this->systemAccount('vat_input', $tid), $c->tax_amount]] : []),
            ...($c->retention_amount ? [[$this->systemAccount('subcontractor_retention', $tid), -$c->retention_amount, $c->supplier_id]] : []),
            ...($c->withholding_amount ? [[$this->systemAccount('withholding_payable', $tid), -$c->withholding_amount]] : []),
            [$payable, -($c->net + $c->advance_deduction), $c->supplier_id],
        ], $c->project_id);
    }

    private function claimInvoice(ProgressClaim $c, float $amount, mixed $date, mixed $due, string $label, float $tax = 0): void
    {
        if ($amount < 0.01) {
            return;
        }
        $client = $c->client;
        (new Invoice)->forceFill([
            'tenant_id' => $c->tenant_id, 'progress_claim_id' => $c->id, 'client_id' => $c->client_id, 'client_name' => $client->name,
            'client_email' => $client->email, 'client_phone' => $client->phone, 'contract_id' => $c->contract_id, 'project_id' => $c->project_id,
            'items' => [['description' => $label, 'quantity' => 1, 'rate' => $amount, 'amount' => $amount]],
            'subtotal' => $amount - min($tax, $amount), 'tax_rate' => 0, 'tax_amount' => min($tax, $amount), 'total' => $amount, 'currency' => 'EGP', 'status' => 'sent',
            'invoice_date' => $date, 'due_date' => $due ?? $date, 'description' => $label, 'sent_at' => now(),
            'fiscal_period_id' => FiscalPeriod::forPosting($date)?->id,
        ])->save();
    }

    /** الإفراج عن المحتجز كله أو جزء منه: يصبح مستحقاً للتحصيل من العميل أو للسداد للمقاول. */
    public function releaseRetention(ProgressClaim $claim, float $amount, string $date): void
    {
        $this->atomic(function () use ($claim, $amount, $date) {
            $c = ProgressClaim::lockForUpdate()->findOrFail($claim->id);
            if ($c->status !== 'approved' || $amount > round($c->retention_amount - $c->retention_released, 2)) {
                $this->fail('المبلغ أكبر من المحتجز المتبقي في المستخلص');
            }
            $c->forceFill(['retention_released' => round($c->retention_released + $amount, 2)])->save();
            $label = 'إفراج عن محتجز مستخلص '.$c->number;
            if ($c->direction === 'client') {
                $this->claimInvoice($c, $amount, $date, $date, $label);
                $lines = [[$this->account($c->tenant_id, 'revenue', '4100', 'الإيرادات'), $amount], [$this->systemAccount('client_retention', $c->tenant_id), -$amount]];
            } else {
                $lines = [[$this->systemAccount('subcontractor_retention', $c->tenant_id), $amount, $c->supplier_id], [$this->payable($c->tenant_id), -$amount, $c->supplier_id]];
            }
            $this->entry('progress_claim_retention', $c->id, $c->tenant_id, $date, $label, $lines, $c->project_id);
        });
    }

    public function cancelClaim(ProgressClaim $claim): void
    {
        $this->atomic(function () use ($claim) {
            $c = ProgressClaim::lockForUpdate()->findOrFail($claim->id);
            if ($c->status !== 'approved') {
                $this->fail('المستخلص غير معتمد');
            }
            if (ProgressClaim::series($c->direction, $c->project_id, $c->supplier_id)->where('id', '>', $c->id)->exists()) {
                $this->fail('ألغِ المستخلص الأحدث في نفس المشروع أولاً');
            }
            if (Payment::whereIn('invoice_id', $c->invoices()->select('id'))->where('status', 'completed')->exists()) {
                $this->fail('لا يمكن إلغاء مستخلص عليه تحصيل؛ غيّر حالة التحصيل إلى «ملغى» أولاً');
            }
            if (CreditNote::whereIn('invoice_id', $c->invoices()->select('id'))->where('status', '!=', 'rejected')->exists()) {
                $this->fail('لا يمكن إلغاء مستخلص على فاتورته إشعار ائتمان');
            }
            if ($c->direction === 'subcontractor') {
                $open = collect($this->payableAging(now()->addYears(50))['invoices'])->whereIn('reference_type', ['progress_claim', 'progress_claim_retention'])
                    ->where('reference_id', $c->id)->sum('remaining');
                if ($open < $c->net + $c->retention_released - 0.005) {
                    $this->fail('لا يمكن إلغاء مستخلص مقاول مسدد كلياً أو جزئياً؛ احذف دفعاته أولاً');
                }
            }
            $c->forceFill(['status' => 'cancelled', 'retention_released' => 0])->save();
            $c->invoices->each->delete(); // حذف الفاتورة يعكس قيدها
            $this->reverseLive('progress_claim', $c->id);
            $this->reverseLive('progress_claim_retention', $c->id);
        });
    }

    // ─── فواتير الموردين ──────────────────────────────────────────

    public function saveSupplierInvoice(SupplierInvoice $invoice): void
    {
        $this->atomic(function () use ($invoice) {
            $invoice->save();
            $this->reverseLive('supplier_invoice', $invoice->id, edit: true);
            $tid = $invoice->tenant_id;
            // بضاعة الأمر المستلَم مسجلة على المورد من يوم الاستلام: يُرحَّل الفرق فقط
            $received = 0.0;
            if ($invoice->supply_order_id) {
                $received = $this->liveEntries(SupplyOrder::class, $invoice->supply_order_id)->sum('total_debit')
                    - $this->liveEntries('supplier_return', $invoice->supply_order_id)->sum('total_debit');
                if ($received <= 0) {
                    $this->fail('أمر التوريد لم يُستلم بعد؛ استلمه أولاً ثم سجّل فاتورته');
                }
            }
            $base = round($invoice->subtotal - $received, 2);
            $this->entry('supplier_invoice', $invoice->id, $tid, $invoice->invoice_date, 'فاتورة مورد '.$invoice->invoice_number.' - '.$invoice->supplier->name, [
                [ChartOfAccount::findOrFail($invoice->account_id), $base],
                ...($invoice->tax_amount ? [[$this->systemAccount('vat_input', $tid), $invoice->tax_amount]] : []),
                [$this->payable($tid), -($base + $invoice->tax_amount), $invoice->supplier_id],
            ], $invoice->project_id, CostCenter::idForProject($invoice->project_id) ?? $invoice->cost_center_id);
        });
    }

    public function deleteSupplierInvoice(SupplierInvoice $invoice): void
    {
        $this->atomic(function () use ($invoice) {
            $this->reverseLive('supplier_invoice', $invoice->id);
            $invoice->delete();
        });
    }

    // ─── الالتزامات ───────────────────────────────────────────────

    public function saveLiability(Liability $liability): void
    {
        $this->atomic(function () use ($liability) {
            if ($liability->exists && $liability->amount < (float) $liability->payments()->sum('amount')) {
                $this->fail('المبلغ أقل من المسدد بالفعل');
            }
            $liability->save();
            if (! $liability->wasRecentlyCreated && ! $liability->wasChanged(['amount', 'account_id', 'offset_account_id', 'issue_date', 'project_id', 'cost_center_id'])) {
                return;
            }
            $this->postLiability($liability);
        });
    }

    private function postLiability(Liability $liability): void
    {
        $this->reverseLive('liability', $liability->id, edit: true);
        if ($liability->offset_account_id) {
            $this->entry('liability', $liability->id, $liability->tenant_id, $liability->issue_date, 'التزام: '.$liability->description.' - '.$liability->party, [
                [ChartOfAccount::findOrFail($liability->offset_account_id), $liability->amount],
                [ChartOfAccount::findOrFail($liability->account_id), -$liability->amount],
            ], $liability->project_id, $liability->cost_center_id);
        }
    }

    public function payLiability(Liability $liability, array $data): void
    {
        $this->atomic(function () use ($liability, $data) {
            $liability = Liability::lockForUpdate()->findOrFail($liability->id);
            if ((float) $data['amount'] > round($liability->amount - (float) $liability->payments()->sum('amount'), 2)) {
                $this->fail('المبلغ أكبر من المتبقي على الالتزام');
            }
            $payment = $liability->payments()->create($data + ['tenant_id' => $liability->tenant_id, 'created_by' => auth()->id()]);
            $this->entry('liability_payment', $payment->id, $liability->tenant_id, $payment->payment_date, 'سداد التزام: '.$liability->description.' - '.$liability->party, [
                [ChartOfAccount::findOrFail($liability->account_id), $payment->amount],
                [$this->cashAccountFor($liability->tenant_id, $payment->payment_method, $payment->bank_account_id), -$payment->amount],
            ], $liability->project_id, $liability->cost_center_id);
        });
    }

    public function deleteLiabilityPayment(LiabilityPayment $payment): void
    {
        $this->atomic(function () use ($payment) {
            $this->reverseLive('liability_payment', $payment->id);
            $payment->delete();
        });
    }

    public function deleteLiability(Liability $liability): void
    {
        $this->atomic(function () use ($liability) {
            if ($liability->payments()->exists()) {
                $this->fail('لا يمكن حذف التزام عليه سداد؛ احذف السداد أولاً');
            }
            $this->reverseLive('liability', $liability->id);
            $liability->delete();
        });
    }

    // ─── الخزينة ──────────────────────────────────────────────────

    /** حساب الدليل لبنك أو خزينة؛ الفارغ = النقدية الرئيسية. */
    private function moneyAccount(?int $tid, ?int $bankAccountId): ChartOfAccount
    {
        if (! $bankAccountId) {
            return $this->cashAccountFor($tid, 'cash', null);
        }

        return BankAccountChoice::linked($tid, null)->firstWhere('id', $bankAccountId)?->account
            ?? throw new \Exception('الحساب البنكي أو الخزينة غير نشط أو غير مربوط بدليل الحسابات');
    }

    /** حساب النقدية الرئيسية، أو null لدفاتر بلا حساب نقدية. */
    public function mainCash(): ?ChartOfAccount
    {
        return $this->resolveDefaultCashAccount($this->resolveFinanceTenantId());
    }

    public function transfer(array $data): CashTransfer
    {
        return $this->atomic(function () use ($data) {
            return $this->postTransfer(CashTransfer::create($data + ['created_by' => auth()->id()]));
        });
    }

    private function postTransfer(CashTransfer $transfer): CashTransfer
    {
        $from = $this->moneyAccount($transfer->tenant_id, $transfer->from_bank_account_id);
        $to = $this->moneyAccount($transfer->tenant_id, $transfer->to_bank_account_id);
        if ($from->is($to)) {
            $this->fail('اختر حسابين مختلفين للتحويل');
        }
        // shortcut: لا تحويل بين عملتين؛ يحتاج سعر صرف وحساب فروق عملة
        if (($transfer->from?->currency ?? 'EGP') !== ($transfer->to?->currency ?? 'EGP')) {
            $this->fail('التحويل بين حسابين بعملتين مختلفتين غير مدعوم؛ سجّله بقيد يومية');
        }
        $this->entry('cash_transfer', $transfer->id, $transfer->tenant_id, $transfer->transfer_date, "{$transfer->type_label} من {$from->account_name} إلى {$to->account_name}", [
            [$to, $transfer->amount], [$from, -$transfer->amount],
        ], $transfer->project_id, CostCenter::idForProject($transfer->project_id) ?? $transfer->cost_center_id);

        return $transfer;
    }

    public function deleteTransfer(CashTransfer $transfer): void
    {
        $this->atomic(function () use ($transfer) {
            // الحذف يسحب المبلغ من المستلم
            foreach ($this->liveEntries('cash_transfer', $transfer->id) as $entry) {
                $line = $entry->lines()->where('debit_amount', '>', 0)->first();
                $this->ensureCash($line->account, (float) $line->debit_amount, $transfer->transfer_date);
            }
            $this->reverseLive('cash_transfer', $transfer->id);
            $transfer->delete();
        });
    }

    /** نقل الشيك لحالة جديدة. التحصيل/الصرف يُنشئ دفعة العميل أو المورد، والارتداد يحذفها فينعكس قيدها. */
    public function moveCheque(Cheque $cheque, string $status, ?string $date, ?int $bankAccountId): void
    {
        $this->atomic(function () use ($cheque, $status, $date, $bankAccountId) {
            $c = Cheque::lockForUpdate()->findOrFail($cheque->id);
            if (! in_array($status, Cheque::NEXT[$c->status], true)) {
                $this->fail('لا يمكن نقل الشيك من «'.Cheque::STATUSES[$c->status].'» إلى «'.Cheque::STATUSES[$status].'»');
            }
            $c->fill(['status' => $status, 'bank_account_id' => $bankAccountId ?? $c->bank_account_id]);
            if (in_array($status, ['deposited', 'collected', 'cleared'], true) && ! $c->bank_account_id) {
                $this->fail('اختر الحساب البنكي');
            }
            if (in_array($status, ['collected', 'cleared'], true)) {
                $c->settled_at = $date ?? now()->toDateString();
                $this->settleCheque($c);
            } elseif ($c->settled_at) {
                [$payment, $supplierPayment] = [$c->payment_id, $c->supplier_payment_id];
                $c->fill(['payment_id' => null, 'supplier_payment_id' => null, 'settled_at' => null])->save();
                if ($payment) {
                    $this->reverseLive('payment', $payment); // حذف التحصيل وحده لا يعكس قيده
                    Payment::find($payment)?->delete();
                }
                SupplierPayment::find($supplierPayment)?->delete();
                $this->reverseLive('cheque', $c->id);
            }
            $c->save();
        });
    }

    private function settleCheque(Cheque $c): void
    {
        $common = [
            'tenant_id' => $c->tenant_id, 'amount' => $c->amount, 'payment_date' => $c->settled_at, 'payment_method' => 'cheque',
            'bank_account_id' => $c->bank_account_id, 'notes' => 'شيك رقم '.$c->number, 'created_by' => auth()->id(),
        ];
        $bank = $this->moneyAccount($c->tenant_id, $c->bank_account_id);
        // المشروع يحدد مركزه؛ وبلا مشروع المركز المختار على الشيك
        $center = CostCenter::idForProject($c->project_id) ?? $c->cost_center_id;
        $common += array_filter(['cost_center_id' => $center]);
        if ($c->client_id) {
            $c->payment_id = Payment::create($common + [
                // بلا فاتورة = دفعة مقدمة من العميل، لا إيراد
                'is_advance' => ! $c->invoice_id,
                'client_id' => $c->client_id, 'client_name' => $c->client->name, 'invoice_id' => $c->invoice_id, 'invoice_number' => $c->invoice?->invoice_number,
                'currency' => 'EGP', 'status' => 'completed', 'processed_at' => now(), 'reference_number' => $c->number,
                'fiscal_period_id' => FiscalPeriod::forPosting($c->settled_at)?->id,
            ])->id;
        } elseif ($c->supplier_id) {
            $c->supplier_payment_id = SupplierPayment::create($common + ['supplier_id' => $c->supplier_id, 'project_id' => $c->project_id])->id;
        } else {
            $sign = $c->direction === 'incoming' ? 1 : -1;
            $this->entry('cheque', $c->id, $c->tenant_id, $c->settled_at, 'شيك '.Cheque::DIRECTIONS[$c->direction]." رقم {$c->number} - {$c->party}", [
                [$bank, $sign * $c->amount], [ChartOfAccount::findOrFail($c->account_id), -$sign * $c->amount],
            ], $c->project_id, $center);
        }
    }

    // ─── التسهيلات والضمانات والاعتمادات ──────────────────────────

    public function postMovement(BankInstrumentMovement $m, string $date): void
    {
        $this->atomic(function () use ($m, $date) {
            $doc = BankInstrument::lockForUpdate()->with('movements')->findOrFail($m->bank_instrument_id);
            if ($m->fresh()?->posted_on) {
                $this->fail('الحركة مسجلة بالفعل');
            }
            if (in_array($doc->status, BankInstrument::FINAL, true)) {
                $this->fail('المستند مغلق: لا تُرحّل عليه حركات');
            }
            $position = $doc->position();
            $limit = match ($m->type) {
                'drawdown', 'payment' => [$position['available'], 'المبلغ أكبر من المتاح'],
                'repayment' => [$position['used'], 'المبلغ أكبر من المستخدم من التسهيل'],
                'cover_hold' => [round($doc->amount - $position['cover'], 2), 'الغطاء أكبر من قيمة المستند'],
                'cover_release', 'forfeit' => [$position['cover'], 'المبلغ أكبر من الغطاء المحجوز'],
                default => null,
            };
            if ($limit && $m->amount > $limit[0]) {
                $this->fail("{$limit[1]} ({$limit[0]})");
            }
            // المصادرة: الغطاء محجوز أصلاً فلا تمر على البنك، وتُحمَّل على حساب المصروف المختار
            $forfeit = $m->type === 'forfeit';
            $m->fill(['posted_on' => $date, 'tenant_id' => $doc->tenant_id, 'bank_account_id' => $forfeit ? null : ($m->bank_account_id ?? $doc->bank_account_id)])->save();
            $tid = $doc->tenant_id;
            $value = round($m->amount * $m->exchange_rate, 2);
            $label = BankInstrument::KINDS[$doc->kind]['movements'][$m->type].' - '.$doc->number;
            if ($forfeit) {
                $this->entry('bank_instrument', $m->id, $tid, $date, $label, [
                    [ChartOfAccount::findOrFail($m->account_id), $value], [$this->systemAccount('guarantee_cover', $tid), -$value],
                ], $doc->project_id);

                return;
            }
            if (! $m->bank_account_id) {
                $this->fail('اختر الحساب البنكي الذي تمت عليه الحركة');
            }
            $bank = $this->moneyAccount($tid, $m->bank_account_id);
            [$other, $bankSign] = match ($m->type) {
                'drawdown' => [$this->systemAccount('bank_loans', $tid), 1],
                'repayment' => [$this->systemAccount('bank_loans', $tid), -1],
                'cover_hold' => [$this->systemAccount('guarantee_cover', $tid), -1],
                'cover_release' => [$this->systemAccount('guarantee_cover', $tid), 1],
                // تسييل الضمان خسارة على مشروعه، وسداد الاعتماد من ذمة المورد
                'payment' => [$doc->kind === 'guarantee' ? $this->systemAccount('guarantee_loss', $tid) : $this->payable($tid), -1],
                'fee' => [$this->systemAccount('bank_charges', $tid), -1],
            };
            $this->entry('bank_instrument', $m->id, $tid, $date, $label, [
                [$bank, $bankSign * $value], [$other, -$bankSign * $value, $m->type === 'payment' && $doc->kind === 'lc' ? $doc->supplier_id : null],
            ], $doc->project_id);
        });
    }

    public function deleteMovement(BankInstrumentMovement $m): void
    {
        $this->atomic(function () use ($m) {
            $this->reverseLive('bank_instrument', $m->id);
            $instrumentId = $m->bank_instrument_id;
            $m->delete();
            $doc = BankInstrument::with('movements')->findOrFail($instrumentId);
            $position = $doc->position();
            if ($doc->status === 'called' && $position['used'] <= 0) {
                $this->fail('الخطاب حالته «مُسيَّل»؛ غيّر حالته قبل حذف حركة التسييل');
            }
            if ($position['cover'] < 0 || $position['used'] < 0) {
                $this->fail('احذف السداد أو تحرير الغطاء المترتب على هذه الحركة أولاً');
            }
        });
    }

    // ─── الاستعادة من سلة المحذوفات ───────────────────────────────

    /** الحذف عكس القيد، فالاستعادة ترحّله من جديد بنفس تاريخ المستند (وتُرفض إن كانت فترته مغلقة). */
    public function restore(\Illuminate\Database\Eloquent\Model $doc): void
    {
        $this->atomic(function () use ($doc) {
            $taken = match (true) {
                $doc instanceof SupplierInvoice => match (true) {
                    SupplierInvoice::where('supplier_id', $doc->supplier_id)->where('invoice_number', $doc->invoice_number)->exists() => 'سُجلت فاتورة بنفس الرقم لنفس المورد بعد حذف هذه',
                    $doc->supply_order_id && SupplierInvoice::where('supply_order_id', $doc->supply_order_id)->exists() => 'أمر التوريد له فاتورة أخرى الآن',
                    default => null,
                },
                $doc instanceof BankInstrument => BankInstrument::where($doc->only(['kind', 'bank_name', 'number']))->exists() ? 'سُجل مستند بنفس الرقم لنفس البنك بعد حذف هذا' : null,
                // كميات المستخلص التالي بُنيت على ما قبله: لا يُحشر بينهما
                $doc instanceof ProgressClaim => ProgressClaim::series($doc->direction, $doc->project_id, $doc->supplier_id)
                    ->where(fn ($q) => $q->where('id', '>', $doc->id)->orWhereIn('status', ['draft', 'submitted']))->exists() ? 'يوجد مستخلص أحدث أو غير معتمد لنفس المشروع' : null,
                $doc instanceof Payment => match (true) {
                    $doc->isJourneyFee() => 'دفعة من رحلة العميل؛ سجّل الاستلام من الرحلة',
                    $doc->custody_id && $doc->custody?->status !== \App\Models\Custody::STATUS_APPROVED => 'العهدة المحصَّل عليها لم تعد مفتوحة',
                    $doc->invoice?->status === 'cancelled' => 'الفاتورة ملغاة',
                    // حذف التحصيل أعاد الشيك «مودع»: الاستعادة ثم تحصيله تسجّل المبلغ مرتين
                    $doc->payment_method === 'cheque' && $doc->reference_number && Cheque::where('direction', 'incoming')->where('number', $doc->reference_number)->exists() => 'تحصيل شيك؛ حصّله من صفحة الشيكات',
                    default => null,
                },
                $doc instanceof Expense => $doc->category === 'تدريب' && ! \App\Models\TrainingNomination::where('expense_id', $doc->id)->exists() ? 'ترشيح التدريب الخاص به أُلغي' : null,
                $doc instanceof Budget => Budget::where($doc->only(['type', 'year', 'quarter', 'project_id', 'account_id']))->exists() ? 'توجد موازنة لنفس البند والفترة' : null,
                $doc instanceof CostCenter => CostCenter::where('code', $doc->code)->exists() ? 'الكود مستخدم في مركز آخر' : null,
                default => null,
            };
            $taken && $this->fail("لا يمكن الاستعادة: {$taken}");

            $doc->restore();
            if ($doc instanceof Payment && $doc->invoice && $doc->status === 'completed'
                && round((float) $doc->invoice->payments()->completed()->sum('amount'), 2) > round((float) $doc->invoice->total - $doc->invoice->creditedAmount(), 2)) {
                $this->fail('لا يمكن الاستعادة: المبلغ أكبر من المتبقي على الفاتورة');
            }
            match (true) {
                $doc instanceof Invoice => app(AutoEntryService::class)->createEntryFromInvoice($doc),
                $doc instanceof Payment => app(AutoEntryService::class)->createEntryFromPayment($doc, true),
                $doc instanceof Expense => app(AutoEntryService::class)->createEntryFromExpense($doc, true, true),
                $doc instanceof SupplierInvoice => $this->saveSupplierInvoice($doc),
                $doc instanceof Liability => $this->postLiability($doc),
                $doc instanceof CashTransfer => $this->postTransfer($doc),
                default => null, // الشيك المعلق والمستند البنكي بلا حركات والمستخلص المسودة: لا قيد لها
            };
        });
    }
}
