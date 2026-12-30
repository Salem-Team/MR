<?php

namespace App\Services\Finance;

use App\Models\ClientFileInvoice;
use App\Models\ClientFileInvoicePayment;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\ModuleSetting;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\Trip;
use App\Support\FinanceBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class JournalEntryService
{
    /**
     * Create a new journal entry
     */
    public function createEntry(array $data, array $lines, ?int $costCenterId = null): JournalEntry
    {
        if (empty($data['fiscal_period_id'])) {
            $data['fiscal_period_id'] = FiscalPeriod::forPosting(\Carbon\Carbon::parse($data['entry_date']))?->id;
        }

        $data['branch_id'] ??= FinanceBranch::forEntry($data, $costCenterId ?? (array_column($lines, 'cost_center_id')[0] ?? null));

        return DB::transaction(function () use ($data, $lines, $costCenterId) {
            $entry = JournalEntry::create($data);

            // مركز المستند لا يُورَّث لحساب لا يقبل مراكز التكلفة
            $noCenter = $costCenterId
                ? ChartOfAccount::whereIn('id', array_column($lines, 'account_id'))->where('cost_center_policy', 'not_accepted')->pluck('id')->all()
                : [];

            foreach ($lines as $line) {
                $entry->lines()->create($line + ['cost_center_id' => in_array($line['account_id'], $noCenter) ? null : $costCenterId]);
            }

            $entry->recalculateTotals();

            return $entry;
        });
    }

    /** مركز تكلفة المستند: المحدد صراحة، وإلا مركز مشروعه (مباشرة أو عبر فاتورته). */
    public function costCenterFor(?Model $source): ?int
    {
        if (! $source) {
            return null;
        }
        $attributes = $source->getAttributes();

        return $attributes['cost_center_id']
            ?? CostCenter::idForProject($attributes['project_id'] ?? null)
            ?? ($source instanceof Payment || $source instanceof CreditNote ? $this->costCenterFor($source->invoice) : null)
            ?? ($source instanceof Payment || $source instanceof Invoice ? CostCenter::idForClient($source->client_id) : null);
    }

    /**
     * Post a journal entry
     */
    public function postEntry(JournalEntry $entry, int $userId): void
    {
        if ($entry->status !== 'draft') {
            throw new \Exception('لا يمكن ترحيل إلا القيود المسودة');
        }

        if (! $entry->isBalanced()) {
            throw new \Exception('لا يمكن ترحيل قيد غير متوازن');
        }

        DB::transaction(function () use ($entry, $userId) {
            // القيد اليدوي للمحاسب والعكس تصحيح: لا يُمنعان
            if ($entry->reference_type && $entry->reference_type !== 'journal_entry_reversal') {
                foreach ($entry->lines->groupBy('account_id') as $lines) {
                    $this->ensureCash($lines[0]->account, (float) $lines->sum('credit_amount') - (float) $lines->sum('debit_amount'), $entry->entry_date);
                }
            }
            $entry->post($userId);
        });
    }

    /**
     * النقدية (الخزائن والنقدية الرئيسية) لا تنزل تحت الصفر: أقل رصيد من تاريخ الصرف فصاعداً يجب أن يغطي المبلغ.
     * البنك مستثنى لأنه قد يكون على المكشوف.
     */
    protected function ensureCash(ChartOfAccount $account, float $amount, mixed $date): void
    {
        if ($amount < 0.01) {
            return;
        }
        $money = BankAccount::withoutGlobalScope('finance_branch')->where('account_id', $account->id)->where('status', '!=', 'closed')->get(['kind', 'opening_balance']);
        if ($money->isEmpty() ? ! $this->resolveDefaultCashAccount($account->tenant_id)?->is($account) : ! $money->contains('kind', 'cash')) {
            return;
        }
        ChartOfAccount::whereKey($account->id)->lockForUpdate()->first(); // صرفان متزامنان لا يأخذان نفس الرصيد
        $date = \Carbon\Carbon::parse($date)->toDateString();
        $balance = (float) $account->opening_balance ?: ($money->count() === 1 ? (float) $money[0]->opening_balance : 0.0);
        // العكس يُحسب بتاريخ القيد الأصلي، فتعديل مستند قديم لا يبدو كأنه صُرف مرتين
        $days = JournalEntryLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_entry_lines.journal_entry_id')
            ->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'e.reference_id')->where('e.reference_type', 'journal_entry_reversal'))
            ->where('journal_entry_lines.account_id', $account->id)->where('e.status', 'posted')
            ->groupByRaw('COALESCE(o.entry_date, e.entry_date)')->orderBy('day')
            ->selectRaw('COALESCE(o.entry_date, e.entry_date) as day, SUM(journal_entry_lines.debit_amount - journal_entry_lines.credit_amount) as net')->toBase()->get();
        $before = $days->filter(fn ($d) => substr((string) $d->day, 0, 10) <= $date);
        $lowest = $balance += (float) $before->sum('net');
        foreach ($days->slice($before->count()) as $day) {
            $lowest = min($lowest, $balance += (float) $day->net);
        }
        if ($amount > round($lowest, 2) + 0.001) {
            throw ValidationException::withMessages(['ledger' => "رصيد «{$account->account_name}» لا يكفي: المتاح ".number_format(max($lowest, 0), 2)." من تاريخ {$date}، والمطلوب ".number_format($amount, 2).'. سجّل إيداعاً أو الرصيد الافتتاحي أولاً']);
        }
    }

    /**
     * Same resolution rules as ReportService / BelongsToTenant (HTTP, queue+Auth::login, tests).
     */
    protected function resolveFinanceTenantId(): ?int
    {
        return ChartOfAccount::financeTenantId();
    }

    protected function tenantIdFromModel(?object $model): ?int
    {
        if (! is_object($model) || ! isset($model->tenant_id)) {
            return null;
        }
        $v = $model->tenant_id;

        return $v === null || $v === '' ? null : (int) $v;
    }

    protected function coaTable(): string
    {
        return (new ChartOfAccount)->getTable();
    }

    /**
     * Base query for chart rows visible to a tenant (shared-DB SaaS).
     * When $tenantId is null, no tenant filter (console, legacy tests, single-ledger).
     */
    protected function coaQuery(?int $tenantId): Builder
    {
        $q = ChartOfAccount::query();
        if ($tenantId !== null && Schema::hasColumn($this->coaTable(), 'tenant_id')) {
            $q->where($this->coaTable().'.tenant_id', $tenantId);
        }

        return $q;
    }

    /**
     * Prefer tenant-scoped COA; if none, fall back to rows with null tenant_id (legacy installs).
     *
     * @param  callable(Builder):void  $scope
     */
    protected function firstMatchingChartAccount(callable $scope, ?int $tenantId = null): ?ChartOfAccount
    {
        $tid = $tenantId ?? $this->resolveFinanceTenantId();
        $q = $this->coaQuery($tid);
        $scope($q);
        $found = $q->orderBy('account_code')->first(); // 1100 قبل 110001
        if ($found) {
            return $found;
        }
        if ($tid !== null && Schema::hasColumn($this->coaTable(), 'tenant_id')) {
            $q2 = ChartOfAccount::query();
            $scope($q2);
            $q2->whereNull($this->coaTable().'.tenant_id');

            return $q2->orderBy('account_code')->first();
        }

        return null;
    }

    /**
     * Default cash account in assets: ChartOfAccountsSeeder uses 1100 (النقدية); older DBs may use 10xx.
     */
    protected function resolveDefaultCashAccount(?int $tenantId = null): ?ChartOfAccount
    {
        return $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where(function ($q2) {
                    $q2->where('account_code', 'like', '1100%')
                        ->orWhere('account_code', 'like', '1000%');
                })
                ->orderByRaw("CASE WHEN account_code LIKE '1100%' THEN 0 ELSE 1 END");
        }, $tenantId);
    }

    /** حساب الصرف حسب طريقة الدفع: النقدي من خزينة فرع المستند إن وُجدت وإلا النقدية الرئيسية، وغيره على حساب البنك المختار. */
    protected function cashAccountFor(?int $tenantId, ?string $method, ?int $bankAccountId, ?Model $source = null): ChartOfAccount
    {
        $nonCash = in_array($method, BankAccountChoice::NON_CASH, true);
        if ($nonCash || ($method === 'other' && $bankAccountId)) {
            $banks = BankAccountChoice::linked($tenantId);
            $bank = $bankAccountId ? $banks->firstWhere('id', $bankAccountId) : ($banks->count() === 1 ? $banks->first() : null);
            if (! $bank) {
                throw new \Exception($banks->isEmpty()
                    ? 'لا يوجد حساب بنكي نشط مربوط بدليل الحسابات'
                    : 'يجب اختيار الحساب البنكي');
            }

            return $bank->account;
        }
        if ($bankAccountId && $treasury = BankAccountChoice::linked($tenantId, 'cash')->firstWhere('id', $bankAccountId)) {
            return $treasury->account;
        }

        return FinanceBranch::treasuryAccount(FinanceBranch::of($source))
            ?? $this->resolveDefaultCashAccount($tenantId)
            ?? throw new \Exception('يجب إعداد حساب نقدي (1100) في دليل الحسابات');
    }

    /** حساب العهد (1300): يُدين به التحصيل المستلم على عهدة موظف بدل النقدية/البنك. */
    protected function resolveCustodyAccount(?int $tenantId): ChartOfAccount
    {
        return $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')->where('account_code', 'like', '1300%');
        }, $tenantId) ?? throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
    }

    /**
     * Create journal entry from an invoice
     */
    public function createFromInvoice(Invoice $invoice): JournalEntry
    {
        $tid = $this->tenantIdFromModel($invoice);
        $receivableAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1200%');
        }, $tid);
        $revenueAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'revenue')
                ->where('account_code', 'like', '4100%');
        }, $tid);

        if (! $receivableAccount || ! $revenueAccount) {
            throw new \Exception('يجب إعداد حسابات الذمم المدينة والإيرادات في دليل الحسابات');
        }

        $lines = [
            [
                'account_id' => $receivableAccount->id,
                'description' => 'ذمم مدينة - فاتورة '.$invoice->invoice_number,
                'debit_amount' => $invoice->toEgp($invoice->total),
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $revenueAccount->id,
                'description' => 'إيرادات - فاتورة '.$invoice->invoice_number,
                'debit_amount' => 0,
                'credit_amount' => 0, // يُحسب بعد الضريبة والمحتجز
                'line_order' => 2,
            ],
        ];

        // الضريبة التزام لا إيراد (فاتورة المستخلص ضريبتها في قيد المستخلص)، ومحتجز الضمان أصل على العميل
        $documents = app(FinanceDocumentService::class);
        $tax = $invoice->progress_claim_id ? 0.0 : $invoice->toEgp($invoice->tax_amount);
        $retention = $invoice->is_tax_invoice ? $invoice->toEgp($invoice->retention_amount) : 0.0;
        // الإيراد هو الباقي: كسور التقريب بعد التحويل لا تُخل بتوازن القيد
        $lines[1]['credit_amount'] = round($lines[0]['debit_amount'] + $retention - $tax, 2);
        if ($tax > 0) {
            $lines[] = ['account_id' => $documents->systemAccount('vat_output', $tid)->id, 'description' => 'ضريبة القيمة المضافة - فاتورة '.$invoice->invoice_number, 'debit_amount' => 0, 'credit_amount' => $tax, 'line_order' => 3];
        }
        if ($retention > 0) {
            $lines[] = ['account_id' => $documents->systemAccount('client_retention', $tid)->id, 'description' => 'محتجز ضمان أعمال - فاتورة '.$invoice->invoice_number, 'debit_amount' => $retention, 'credit_amount' => 0, 'line_order' => 4];
        }

        return $this->createEntry([
            'entry_date' => $invoice->invoice_date ?? now(),
            'description' => 'فاتورة '.$invoice->invoice_number,
            'narration' => 'قيد تلقائي من الفاتورة',
            'reference_type' => 'invoice',
            'reference_id' => $invoice->id,
            'entry_type' => 'AutoSales',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $invoice->created_by ?? 1,
            'fiscal_period_id' => $invoice->fiscal_period_id,
        ], $lines, $this->costCenterFor($invoice));
    }

    /** قيد تحصيل مباشر على ملف عميل: من النقدية إلى الإيرادات. */
    public function createFromClientFilePayment(ClientFileInvoice $invoice, ClientFileInvoicePayment $payment): JournalEntry
    {
        $tid = $this->tenantIdFromModel($invoice);
        $cash = $payment->custody_id ? $this->resolveCustodyAccount($tid) : $this->cashAccountFor($tid, $payment->payment_method, $payment->bank_account_id, $payment);
        $revenue = $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', 'revenue')->where('account_code', 'like', '4100%'), $tid);

        if (! $cash || ! $revenue) {
            throw new \Exception('يجب إعداد حسابي النقدية والإيرادات في دليل الحسابات');
        }

        return $this->createEntry([
            'entry_date' => $payment->payment_date ?? now(),
            'description' => 'دفعة على فاتورة ملف عميل '.$invoice->invoice_number,
            'status' => 'draft',
            'reference_type' => 'client_file_invoice_payment',
            'reference_id' => $payment->id,
            'entry_type' => 'AutoPayment',
            'created_by' => $payment->created_by ?? auth()->id() ?? 1,
            'tenant_id' => $tid,
        ], [
            ['account_id' => $cash->id, 'description' => 'استلام دفعة — '.$invoice->invoice_number, 'debit_amount' => $payment->amount, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $revenue->id, 'description' => 'إيراد ملف عميل — '.$invoice->invoice_number, 'debit_amount' => 0, 'credit_amount' => $payment->amount, 'line_order' => 2],
        ], $payment->cost_center_id ?? CostCenter::idForClient($invoice->clientFile?->client_id));
    }

    /** القيود المرحّلة لمرجع معيّن ولم تُعكس بعد. */
    public function liveEntries(string $type, int $id): \Illuminate\Support\Collection
    {
        $entries = JournalEntry::where('reference_type', $type)->where('reference_id', $id)->where('status', 'posted')->get();
        $reversed = JournalEntry::where('reference_type', 'journal_entry_reversal')->where('status', 'posted')
            ->whereIn('reference_id', $entries->pluck('id'))->pluck('reference_id');

        return $entries->whereNotIn('id', $reversed)->values();
    }

    /** يعكس قيداً مرحّلاً بقيد جديد في فترة اليوم، أو بتاريخ الأصل ($onOriginalDate: تعديل مستند) ما دامت فترته مفتوحة. */
    public function reversePosted(JournalEntry $entry, int $userId, string $reason = '', bool $onOriginalDate = false): JournalEntry
    {
        return DB::transaction(function () use ($entry, $userId, $reason, $onOriginalDate) {
            $reversal = $entry->reverse($userId, $reason);
            $open = $onOriginalDate ? FiscalPeriod::where('status', 'Open')->covering($entry->entry_date)->first() : null;
            $reversal->update($open
                ? ['entry_date' => $entry->entry_date, 'fiscal_period_id' => $open->id]
                : ['fiscal_period_id' => FiscalPeriod::forPosting(now())?->id ?? $entry->fiscal_period_id]);
            $this->postEntry($reversal->load('lines', 'fiscalPeriod'), $userId);

            return $reversal;
        });
    }

    /**
     * Create journal entry from a payment
     */
    public function createFromPayment(Payment $payment): JournalEntry
    {
        $tid = $this->tenantIdFromModel($payment);
        $bankAccount = $payment->bankAccount;
        $cashAccount = FinanceBranch::treasuryAccount(FinanceBranch::of($payment)) ?? $this->resolveDefaultCashAccount($tid);

        if ($payment->custody_id) {
            $cashAccountId = $this->resolveCustodyAccount($tid)->id;
        } elseif ($bankAccount && $bankAccount->account_id) {
            $cashAccountId = $bankAccount->account_id;
        } elseif ($cashAccount) {
            $cashAccountId = $cashAccount->id;
        } else {
            throw new \Exception('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
        }

        // دفعة على فاتورة تسوّي الذمة، ودفعة بدون فاتورة (معاينة، عرض 3D) إيراد مباشر
        [$type, $code] = $payment->invoice_id ? ['assets', '1200%'] : ['revenue', '4100%'];
        $creditAccount = $this->firstMatchingChartAccount(function (Builder $q) use ($type, $code) {
            $q->where('account_type', $type)
                ->where('account_code', 'like', $code);
        }, $tid);

        // قبض بلا فاتورة: المحاسب يقدر يحدد الحساب المقابل بدل الإيراد
        if ($payment->counter_account_id && ! $payment->invoice_id) {
            $creditAccount = ChartOfAccount::find($payment->counter_account_id) ?? $creditAccount;
            if ((int) $creditAccount?->id === (int) $cashAccountId) {
                throw ValidationException::withMessages(['counter_account_id' => 'الحساب المقابل هو نفسه حساب الاستلام']);
            }
        }

        if ($payment->is_advance && ! $payment->invoice_id) {
            // دفعة مقدمة: التزام للعميل حتى تُسترد من مستخلصاته، لا إيراد
            $creditAccount = app(FinanceDocumentService::class)->systemAccount('client_advances', $tid);
        }

        if (! $creditAccount) {
            throw new \Exception('يجب إعداد حسابي الذمم المدينة (1200) والإيرادات (4100) في دليل الحسابات');
        }

        // shortcut: تحويل كل دفعة يُقرَّب وحده، فقد يبقى قرش على ذمة فاتورة أجنبية سُددت على دفعات؛ يُسوّى بقيد يدوي إن لزم
        $received = $payment->toEgp($payment->amount);
        $settled = $payment->settledEgp();
        $lines = [
            [
                'account_id' => $cashAccountId,
                'description' => 'استلام دفعة - فاتورة '.($payment->invoice_number ?? ''),
                'debit_amount' => $received,
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $creditAccount->id,
                'description' => 'دفعة - فاتورة '.($payment->invoice_number ?? ''),
                'debit_amount' => 0,
                'credit_amount' => $settled,
                'line_order' => 2,
            ],
        ];

        // سعر القبض غير سعر الفاتورة: الزيادة ربح (دائن) والنقص خسارة (مدين)
        if (abs($difference = round($received - $settled, 2)) >= 0.01) {
            $lines[] = [
                'account_id' => app(FinanceDocumentService::class)->systemAccount('fx_difference', $tid)->id,
                'description' => 'فرق سعر العملة - فاتورة '.($payment->invoice_number ?? ''),
                'debit_amount' => max(-$difference, 0),
                'credit_amount' => max($difference, 0),
                'line_order' => 3,
            ];
        }

        return $this->createEntry([
            'entry_date' => $payment->payment_date ?? now(),
            'description' => 'دفعة - '.($payment->payment_number ?? ''),
            'narration' => 'قيد تلقائي من الدفعة',
            'reference_type' => 'payment',
            'reference_id' => $payment->id,
            'entry_type' => 'AutoPayment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $payment->created_by ?? 1,
            'fiscal_period_id' => $payment->fiscal_period_id,
        ], $lines, $this->costCenterFor($payment));
    }

    /**
     * Create journal entry from an expense
     */
    public function createFromExpense(Expense $expense): JournalEntry
    {
        $tid = $this->tenantIdFromModel($expense);
        $expenseAccount = $expense->account;
        if (! $expenseAccount) {
            $expenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
                $q->where('account_type', 'expenses')
                    ->where('account_code', 'like', '5200%');
            }, $tid);
        }

        if (! $expenseAccount) {
            throw new \Exception('يجب إعداد حساب مصروف في دليل الحسابات');
        }

        // Get bank account or cash account
        $bankAccount = $expense->bankAccount;
        $cashAccount = FinanceBranch::treasuryAccount(FinanceBranch::of($expense)) ?? $this->resolveDefaultCashAccount($tid);
        $supplierId = $expense->supplier_id;

        if ($supplierId) {
            // مصروف على مورد: ذمة دائنة، والنقدية تتحرك بقيد السداد
            $cashAccountId = app(InventoryPostingService::class)->payable($tid)->id;
        } elseif ($bankAccount && $bankAccount->account_id) {
            $cashAccountId = $bankAccount->account_id;
        } elseif (in_array($expense->payment_method, BankAccountChoice::NON_CASH, true)) {
            // تحويل/شيك بلا بنك محدد: البنك الوحيد، وإلا يُرفض بدل خصمه من الخزينة
            $cashAccountId = $this->cashAccountFor($tid, $expense->payment_method, null, $expense)->id;
        } elseif ($cashAccount) {
            $cashAccountId = $cashAccount->id;
        } else {
            throw new \Exception('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
        }

        $lines = [
            [
                'account_id' => $expenseAccount->id,
                'analysis_id' => $expense->analysis_id,
                'description' => $expense->description,
                'debit_amount' => $expense->toEgp($expense->amount),
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $cashAccountId,
                'supplier_id' => $supplierId,
                'description' => ($supplierId ? 'مستحق للمورد: ' : 'دفع مصروف: ').$expense->description,
                'debit_amount' => 0,
                'credit_amount' => $expense->toEgp($expense->amount),
                'line_order' => 2,
            ],
        ];

        return $this->createEntry([
            'entry_date' => $expense->expense_date ?? now(),
            'description' => 'مصروف - '.($expense->expense_number ?? ''),
            'narration' => 'قيد تلقائي من المصروف',
            'reference_type' => 'expense',
            'reference_id' => $expense->id,
            'entry_type' => 'AutoExpense',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $expense->created_by ?? 1,
            'fiscal_period_id' => $expense->fiscal_period_id,
        ], $lines, $this->costCenterFor($expense));
    }

    /** سداد مصروف مورد: مدين الموردين، دائن النقدية أو البنك. */
    public function createFromExpensePayment(Expense $expense): JournalEntry
    {
        $tid = $this->tenantIdFromModel($expense);
        $inventory = app(InventoryPostingService::class);
        // shortcut: السداد بنفس سعر الاستحقاق؛ سعر سداد مستقل حين يطلبه المحاسب
        $amount = $expense->toEgp($expense->amount);
        // رصيد المورد يشمل استحقاق هذا المصروف؛ لو أقل فقد سُدد من دفعات الموردين ولا يُدفع مرتين
        $outstanding = $inventory->supplierBalances(\Illuminate\Support\Carbon::create(9999, 12, 31))[$expense->supplier_id] ?? 0;
        if ($outstanding + 0.005 < $amount) {
            throw new \Exception('المستحق للمورد أقل من قيمة المصروف؛ راجع دفعات الموردين حتى لا يُسدد مرتين');
        }
        $date = $expense->paid_at ?? $expense->expense_date ?? now();
        $label = 'سداد مصروف '.$expense->expense_number;

        return $this->createEntry([
            'entry_date' => $date,
            'description' => $label,
            'narration' => 'قيد تلقائي من سداد المصروف',
            'reference_type' => 'expense_payment',
            'reference_id' => $expense->id,
            'entry_type' => 'AutoExpense',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $expense->created_by ?? 1,
            'fiscal_period_id' => FiscalPeriod::forPosting($date)?->id,
        ], [
            ['account_id' => $inventory->payable($tid)->id, 'supplier_id' => $expense->supplier_id, 'description' => $label, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $this->cashAccountFor($tid, $expense->payment_method, $expense->bank_account_id, $expense)->id, 'description' => $label, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
        ], $this->costCenterFor($expense));
    }

    /**
     * Create journal entry from payroll: Dr salaries (net + advance) / Cr cash (net) + Cr 1300 (advance).
     * صافي وسلفة صفر: لا قيد.
     */
    public function createFromPayroll(Salary $salary, float $advance = 0): ?JournalEntry
    {
        $tid = $this->tenantIdFromModel($salary);
        $salaryExpenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'expenses')
                ->where('account_code', 'like', '5100%');
        }, $tid);

        if (! $salaryExpenseAccount) {
            throw new \Exception('يجب إعداد حساب مصروف الرواتب في دليل الحسابات');
        }

        $net = round((float) ($salary->net_salary ?? $salary->total ?? 0), 2);
        $employeeShare = round((float) collect($salary->breakdown ?? [])->where('key', 'deduction_insurance')->sum('value'), 2);
        $employerShare = round((float) $salary->employer_insurance, 2);
        $gross = round($net + $advance + $employeeShare, 2);
        if ($gross <= 0 && $employerShare <= 0) {
            return null;
        }

        $user = $salary->user ?? \App\Models\User::find($salary->user_id);
        $userName = $user ? $user->name : 'موظف';

        $period = ($salary->year ?? now()->year).'-'.($salary->month ?? now()->month);

        $lines = [];
        foreach ($gross > 0 ? $this->salaryCostSplit($salary, $gross) : [] as $centerId => $part) {
            $lines[] = [
                'account_id' => $salaryExpenseAccount->id,
                'description' => 'راتب '.$userName.' - '.$period,
                'debit_amount' => $part,
                'credit_amount' => 0,
                'line_order' => count($lines) + 1,
                'cost_center_id' => $centerId ?: null,
            ];
        }
        if ($net > 0) {
            $lines[] = [
                'account_id' => $this->cashAccountFor($tid, $salary->payment_method, $salary->bank_account_id, $salary)->id,
                'description' => 'دفع راتب '.$userName,
                'debit_amount' => 0,
                'credit_amount' => $net,
                'line_order' => count($lines) + 1,
            ];
        }
        if ($advance > 0) {
            $advanceAccount = $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', 'assets')->where('account_code', 'like', '1300%'), $tid)
                ?? throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
            $lines[] = [
                'account_id' => $advanceAccount->id,
                'description' => 'خصم سلفة من راتب '.$userName,
                'debit_amount' => 0,
                'credit_amount' => $advance,
                'line_order' => count($lines) + 1,
            ];
        }

        if ($employeeShare + $employerShare > 0) {
            $account = fn (string $type, string $code, string $name) => $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', $type)->where('account_code', $code), $tid)
                ?? throw new \Exception("يجب إعداد حساب {$name} ({$code}) في دليل الحسابات");
            $payable = $account('liabilities', '2400', 'التأمينات المستحقة');
            if ($employerShare > 0) {
                // 5800 قد يكون «عمولات بنكية» فتحها النظام قبل ظهور التأمينات
                $expense = $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', 'expenses')->where('account_code', '5800')->whereNull('system_key'), $tid)
                    ?? app(FinanceDocumentService::class)->systemAccount('employer_insurance', $tid);
                foreach ($this->salaryCostSplit($salary, $employerShare) as $centerId => $part) {
                    $lines[] = [
                        'account_id' => $expense->id,
                        'description' => 'حصة صاحب العمل في تأمينات '.$userName.' - '.$period,
                        'debit_amount' => $part,
                        'credit_amount' => 0,
                        'line_order' => count($lines) + 1,
                        'cost_center_id' => $centerId ?: null,
                    ];
                }
            }
            $lines[] = [
                'account_id' => $payable->id,
                'description' => 'تأمينات مستحقة عن '.$userName.' - '.$period,
                'debit_amount' => 0,
                'credit_amount' => round($employeeShare + $employerShare, 2),
                'line_order' => count($lines) + 1,
            ];
        }

        return $this->createEntry([
            'entry_date' => $salary->payment_date ?? now(),
            'description' => 'راتب - '.($salary->year ?? now()->year).'-'.($salary->month ?? now()->month),
            'narration' => 'قيد تلقائي من الراتب',
            'reference_type' => 'salary',
            'reference_id' => $salary->id,
            'entry_type' => 'AutoPayroll',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $salary->created_by ?? 1,
            'fiscal_period_id' => $salary->fiscal_period_id ?? null,
        ], $lines);
    }

    /**
     * مراكز تكلفة الراتب: من القيد لو صُرف، وإلا المتوقع بالساعات المعتمدة حتى الآن.
     *
     * @return array{0: bool, 1: array<int, float>} [مرحّل؟، مركز => مبلغ]
     */
    public function salaryCenterAmounts(Salary $salary): array
    {
        $entry = $salary->journalEntries()->with('lines')->first();
        if ($entry) {
            return [true, $entry->lines->where('debit_amount', '>', 0)->groupBy(fn ($l) => (int) $l->cost_center_id)->map->sum('debit_amount')->all()];
        }
        $breakdown = collect($salary->breakdown ?? []);

        return [false, $this->salaryCostSplit($salary, (float) $salary->net_salary
            + (float) $breakdown->whereIn('key', \App\Services\HR\PayrollCalculationService::ADVANCE_KEYS)->sum('value')
            + (float) $breakdown->where('key', 'deduction_insurance')->sum('value')
            + (float) $salary->employer_insurance)];
    }

    /**
     * توزيع تكلفة الراتب على مراكز التكلفة من سجلات الوقت المعتمدة في شهر الراتب، بالساعات أو باليومية (User::projectCostBasis).
     * ما حضره خارج المشاريع (أو لا سجلات أصلاً) على مركز الموظف الافتراضي، وإلا بلا مركز (0). آخر سطر يأخذ الباقي.
     *
     * @return array<int, float> [مركز => مبلغ]
     */
    public function salaryCostSplit(Salary $salary, float $net): array
    {
        $user = \App\Models\User::withoutGlobalScopes()->find($salary->user_id);
        $default = (int) $user?->default_cost_center_id;
        $days = []; // يوم => [مركز => ساعات]
        $attended = []; // يوم => ساعات الحضور
        if ($salary->year && $salary->month) {
            $rows = \App\Models\Timesheet::withoutGlobalScopes()->whereNull('deleted_at')
                ->where('user_id', $salary->user_id)->where('status', 'approved')
                ->whereYear('date', $salary->year)->whereMonth('date', $salary->month)->get(['id', 'project_id', 'date', 'hours']);
            $centers = $rows->pluck('project_id')->unique()->mapWithKeys(fn ($id) => [(int) $id => (int) (CostCenter::idForProject($id) ?? $default)]);
            foreach ($rows->where('hours', '>', 0) as $r) {
                $key = $centers[(int) $r->project_id];
                $day = $r->date->toDateString();
                $days[$day][$key] = ($days[$day][$key] ?? 0) + (float) $r->hours;
            }
            // total_hours مخزنة بالدقائق
            $attended = \App\Models\Attendance::withoutGlobalScope('tenant')->where('user_id', $salary->user_id)->worked()
                ->whereYear('date', $salary->year)->whereMonth('date', $salary->month)->get(['id', 'date', 'total_hours'])
                ->mapWithKeys(fn ($a) => [$a->date->toDateString() => $a->total_hours / 60])->all();
        }
        if (! $days) {
            return [$default => $net];
        }

        // يومان في مشروع لا يحمّلانه راتب الشهر كله: باقي الحضور على المركز الافتراضي
        $byDay = $user?->projectCostBasis() === 'days';
        $hours = [];
        foreach ($days as $centersOfDay) {
            $dayHours = array_sum($centersOfDay);
            foreach ($centersOfDay as $key => $h) {
                // اليومية: اليوم وحدة واحدة مهما كانت ساعاته، وتُقسم بين مشاريع نفس اليوم بنسبة ساعاتها
                $hours[$key] = ($hours[$key] ?? 0) + ($byDay ? $h / $dayHours : $h);
            }
        }
        $total = array_sum($hours);
        $outside = $byDay ? count(array_diff_key($attended, $days)) : array_sum($attended) - $total;
        if ($outside > 0.05) { // فرق التقريب ليس وقتاً خارج المشاريع
            $hours[$default] = ($hours[$default] ?? 0) + $outside;
            $total += $outside;
        }

        // صاحب الراتب الشهري: المشروع يحمل نسبة ساعاته/أيامه من شهر العمل القياسي، والباقي مصاريف عامة
        if ($user && ! $user->isPaidByAttendance() && ($rest = $this->standardWorkUnits($user, (int) $salary->year, (int) $salary->month, $byDay) - $total) > 0.05) {
            $hours[$default] = ($hours[$default] ?? 0) + $rest;
            $total += $rest;
        }

        $split = [];
        $left = $net;
        $last = array_key_last($hours);
        foreach ($hours as $key => $h) {
            $split[$key] = $key === $last ? round($left, 2) : round($net * $h / $total, 2);
            $left -= $split[$key];
        }

        return $split;
    }

    /** أيام (أو ساعات) العمل القياسية في شهر الراتب: ورديته أو العطلة الأسبوعية، ناقص العطلات الرسمية، من تاريخ التعيين. */
    private function standardWorkUnits(\App\Models\User $user, int $year, int $month, bool $byDay): float
    {
        $first = \Illuminate\Support\Carbon::create($year, $month, 1);
        $last = $first->copy()->endOfMonth();
        $shift = $user->currentShift($last);
        $holidays = array_flip(preg_split('/\s+/', (string) ModuleSetting::get('hr.official_holidays', ''), -1, PREG_SPLIT_NO_EMPTY));
        $weekend = (array) ModuleSetting::get('hr.weekend_days', ['fri', 'sat']);

        $days = 0;
        for ($day = $user->joining_date ? $first->copy()->max($user->joining_date) : $first->copy(); $day->lte($last); $day->addDay()) {
            $works = $shift?->is_active && $shift->working_days
                ? $shift->isWorkingDay($day->englishDayOfWeek)
                : ! in_array(strtolower($day->shortEnglishDayOfWeek), $weekend, true);
            $days += $works && ! isset($holidays[$day->toDateString()]) ? 1 : 0;
        }

        return $byDay ? $days : $days * ($shift?->total_working_hours > 0 ? $shift->total_working_hours : 8);
    }

    /**
     * Create journal entry from a trip
     */
    public function createFromTrip(Trip $trip): JournalEntry
    {
        $tid = $this->tenantIdFromModel($trip);
        $transportExpenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'expenses')
                ->where(function ($q2) {
                    $q2->where('account_code', 'like', '5300%')
                        ->orWhere('account_name', 'like', '%نقل%')
                        ->orWhere('account_name', 'like', '%مواصلات%');
                });
        }, $tid);

        if (! $transportExpenseAccount) {
            $transportExpenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
                $q->where('account_type', 'expenses')
                    ->where('account_code', 'like', '5200%');
            }, $tid);
        }

        if (! $transportExpenseAccount) {
            throw new \Exception('يجب إعداد حساب مصروف النقل في دليل الحسابات');
        }

        $cashAccount = $this->cashAccountFor($tid, $trip->payment_method, $trip->bank_account_id, $trip);

        $vehicleName = $trip->vehicle ? $trip->vehicle->name : 'سيارة';
        $driverName = $trip->driver_type === 'employee' && $trip->driver
            ? $trip->driver->name
            : ($trip->external_driver_name ?? 'سائق');

        $lines = [
            [
                'account_id' => $transportExpenseAccount->id,
                'description' => 'تكلفة رحلة: '.$trip->trip_name.' - '.$vehicleName.' - '.$driverName,
                'debit_amount' => $trip->cost,
                'credit_amount' => 0,
                'cost_center_id' => CostCenter::idForProject($trip->project_id),
                'line_order' => 1,
            ],
            [
                'account_id' => $cashAccount->id,
                'description' => 'دفع تكلفة رحلة: '.$trip->trip_name,
                'debit_amount' => 0,
                'credit_amount' => $trip->cost,
                'line_order' => 2,
            ],
        ];

        // Get fiscal period from trip date
        $fiscalPeriod = null;
        if ($trip->trip_date) {
            $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($trip->trip_date)
                ->where('status', 'Open')
                ->first();
        }

        return $this->createEntry([
            'entry_date' => $trip->trip_date ?? now(),
            'description' => 'رحلة: '.$trip->trip_name,
            'narration' => 'قيد تلقائي من رحلة النقل',
            'reference_type' => 'trip',
            'reference_id' => $trip->id,
            'entry_type' => 'Adjustment', // Transport expense; enum has no AutoTransport
            'status' => 'draft',
            'created_by' => auth()->id() ?? $trip->created_by ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines);
    }

    /**
     * Create journal entry from custody (employee advance) when approved
     * Debit: عهدة موظفين (1300), Credit: النقدية (1100)
     */
    public function createFromCustody(Custody $custody, ?float $amount = null, ?\DateTimeInterface $date = null): JournalEntry
    {
        $amount ??= (float) $custody->amount;
        $tid = $this->tenantIdFromModel($custody);
        $custodyAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1300%');
        }, $tid);

        if (! $custodyAccount) {
            throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
        }

        $cashAccount = $this->cashAccountFor($tid, $custody->payment_method, $custody->bank_account_id, $custody);

        $employeeName = $custody->employee?->name ?? 'موظف';

        $lines = [
            [
                'account_id' => $custodyAccount->id,
                'description' => 'عهدة '.$custody->code.' - '.$employeeName,
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $cashAccount->id,
                'description' => 'صرف عهدة '.$custody->code,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'line_order' => 2,
            ],
        ];

        $approvalDate = $date ?? $custody->admin_approved_at ?? $custody->created_at ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($approvalDate)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $approvalDate,
            'description' => 'عهدة '.$custody->code.' - '.$employeeName,
            'narration' => 'قيد تلقائي من اعتماد العهدة',
            'reference_type' => Custody::class,
            'reference_id' => $custody->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $custody->admin_approved_by ?? $custody->created_by ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines, $this->costCenterFor($custody));
    }

    /**
     * Create journal entry for custody settlement (when both accountant and manager approved).
     * Debit: مصروفات عامة (5200), Credit: عهدة موظفين (1300) — لتصفية المصروفات المستهلكة من العهدة.
     */
    public function createCustodySettlementEntry(Custody $custody): ?JournalEntry
    {
        // المعتمد فردياً رُحّل وقت اعتماده؛ يبقى القديم غير المرحّل
        $amount = round((float) $custody->total_expenses - (float) $custody->approvedExpenses()->whereNotNull('journal_entry_id')->sum('amount'), 2);
        if ($amount <= 0) {
            return null;
        }

        $tid = $this->tenantIdFromModel($custody);
        $custodyAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1300%');
        }, $tid);
        if (! $custodyAccount) {
            throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
        }

        $expenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'expenses')
                ->where('account_code', 'like', '5200%');
        }, $tid);
        if (! $expenseAccount) {
            throw new \Exception('يجب إعداد حساب مصروفات عامة (5200) في دليل الحسابات');
        }

        $employeeName = $custody->employee?->name ?? 'موظف';

        // سطر مصروف لكل حساب وتحليل ومركز تكلفة: مركز المصروف وإلا مركز العهدة
        $custodyCenter = $this->costCenterFor($custody);
        $groups = [];
        $add = function (int $account, ?int $analysis, int $center, float $amount) use (&$groups) {
            $key = $account.'-'.$analysis.'-'.$center;
            $groups[$key] ??= [$account, $analysis, $center, 0.0];
            $groups[$key][3] += $amount;
        };
        foreach ($custody->approvedExpenses()->whereNull('journal_entry_id')->get() as $item) {
            $add((int) ($item->account_id ?? $expenseAccount->id), $item->analysis_id, (int) ($this->costCenterFor($item) ?? $custodyCenter), (float) $item->amount);
        }
        $rest = round($amount - array_sum(array_column($groups, 3)), 2);
        if ($rest != 0.0) {
            $add((int) $expenseAccount->id, null, (int) $custodyCenter, $rest);
        }

        $lines = [];
        foreach ($groups as [$accountId, $analysisId, $centerId, $debit]) {
            $lines[] = [
                'account_id' => $accountId,
                'analysis_id' => $analysisId,
                'description' => 'تسوية عهدة '.$custody->code.' - مصروفات مستهلكة - '.$employeeName,
                'debit_amount' => round($debit, 2),
                'credit_amount' => 0,
                'line_order' => count($lines) + 1,
                'cost_center_id' => $centerId ?: null,
            ];
        }
        $lines[] = [
            'account_id' => $custodyAccount->id,
            'description' => 'تسوية عهدة '.$custody->code.' - '.$employeeName,
            'debit_amount' => 0,
            'credit_amount' => $amount,
            'line_order' => count($lines) + 1,
        ];

        $settledAt = $custody->settled_at ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($settledAt)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $settledAt,
            'description' => 'تسوية عهدة '.$custody->code.' - '.$employeeName,
            'narration' => 'قيد تلقائي من تسوية العهدة',
            'reference_type' => Custody::class,
            'reference_id' => $custody->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $custody->settled_by_manager ?? $custody->settled_by_accountant ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines, $custodyCenter);
    }

    /** مصروف عهدة معتمد: مدين المصروفات (5200) / دائن عهد الموظفين (1300). */
    public function createCustodyExpenseEntry(CustodyExpense $expense): JournalEntry
    {
        $custody = $expense->custody;
        $tid = $this->tenantIdFromModel($custody);
        $custodyAccount = $this->resolveCustodyAccount($tid);
        $expenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'expenses')->where('account_code', 'like', '5200%');
        }, $tid);
        if (! $custodyAccount || ! $expenseAccount) {
            throw new \Exception('يجب إعداد حسابي عهدة الموظفين (1300) والمصروفات العامة (5200) في دليل الحسابات');
        }
        $description = 'مصروف عهدة '.$custody->code.' - '.$expense->description;
        $expenseAccount = $expense->account ?? $expenseAccount;

        return $this->createEntry([
            'entry_date' => $expense->expense_date,
            'description' => $description,
            'narration' => 'قيد تلقائي من اعتماد مصروف العهدة',
            'reference_type' => CustodyExpense::class,
            'reference_id' => $expense->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $expense->created_by ?? 1,
            'fiscal_period_id' => \App\Models\Finance\FiscalPeriod::covering($expense->expense_date)->where('status', 'Open')->value('id'),
        ], [
            ['account_id' => $expenseAccount->id, 'analysis_id' => $expense->analysis_id, 'description' => $description, 'debit_amount' => $expense->amount, 'credit_amount' => 0, 'line_order' => 1,
                'cost_center_id' => $this->costCenterFor($expense) ?? $this->costCenterFor($custody)],
            ['account_id' => $custodyAccount->id, 'description' => $description, 'debit_amount' => 0, 'credit_amount' => $expense->amount, 'line_order' => 2,
                'cost_center_id' => null],
        ]);
    }

    /** قيود صرف العهدة السارية (دون ما عُكس منها). */
    private function custodyDisbursements(Custody $custody): \Illuminate\Support\Collection
    {
        return $this->liveEntries(Custody::class, $custody->id)->where('narration', 'قيد تلقائي من اعتماد العهدة')->sortBy('id')->values();
    }

    /** بعد تعديل مبلغ عهدة معتمدة: تُعكس قيود الصرف القديمة ويُرحّل قيد واحد بالمبلغ الجديد بتاريخ اليوم. */
    public function repostCustody(Custody $custody, int $userId): void
    {
        DB::transaction(function () use ($custody, $userId) {
            $this->custodyDisbursements($custody)->each(fn ($entry) => $this->reversePosted($entry, $userId));
            $this->postEntry($this->createFromCustody($custody, null, now()), $userId);
        });
    }

    /**
     * رد متبقي العهدة للخزينة/البنك الذي صُرفت منه عند التسوية.
     * المتبقي دفترياً = المصروف للموظف بقيود مرحّلة + المحصّل من العملاء - المصروفات المعتمدة.
     */
    public function createCustodyReturnEntry(Custody $custody): ?JournalEntry
    {
        $disbursements = $this->custodyDisbursements($custody);
        $leftover = round((float) $disbursements->sum('total_debit') + (float) $custody->collected_amount - (float) $custody->total_expenses, 2);
        if ($leftover <= 0) {
            return null;
        }

        $tid = $this->tenantIdFromModel($custody);
        $custodyAccount = $this->resolveCustodyAccount($tid);
        $cashAccountId = $disbursements->last()?->lines->firstWhere('credit_amount', '>', 0)?->account_id
            ?? $this->resolveDefaultCashAccount($tid)?->id;
        if (! $custodyAccount || ! $cashAccountId) {
            throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) وحساب نقدي في دليل الحسابات');
        }
        $description = 'رد متبقي العهدة '.$custody->code;
        $settledAt = $custody->settled_at ?? now();

        return $this->createEntry([
            'entry_date' => $settledAt,
            'description' => $description,
            'narration' => 'قيد تلقائي من رد متبقي العهدة',
            'reference_type' => Custody::class,
            'reference_id' => $custody->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $custody->settled_by_manager ?? 1,
            'fiscal_period_id' => \App\Models\Finance\FiscalPeriod::covering($settledAt)->where('status', 'Open')->value('id'),
        ], [
            ['account_id' => $cashAccountId, 'description' => $description, 'debit_amount' => $leftover, 'credit_amount' => 0, 'line_order' => 1],
            ['account_id' => $custodyAccount->id, 'description' => $description, 'debit_amount' => 0, 'credit_amount' => $leftover, 'line_order' => 2],
        ]);
    }

    /**
     * Create journal entry from credit note when applied (reduce AR and revenue).
     * Debit: إيرادات (reduction), Credit: الذمم المدينة (reduce receivable).
     */
    public function createFromCreditNote(CreditNote $creditNote): JournalEntry
    {
        $tid = $this->tenantIdFromModel($creditNote);
        $revenueAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'revenue')
                ->where('account_code', 'like', '4100%');
        }, $tid);
        if (! $revenueAccount) {
            throw new \Exception('يجب إعداد حساب إيرادات (4100) في دليل الحسابات');
        }

        $receivableAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1200%');
        }, $tid);
        if (! $receivableAccount) {
            throw new \Exception('يجب إعداد حساب الذمم المدينة (1200) في دليل الحسابات');
        }

        $amount = $creditNote->toEgp($creditNote->amount);
        $lines = [
            [
                'account_id' => $revenueAccount->id,
                'description' => 'إشعار ائتمان '.$creditNote->credit_note_number.' - تخفيض إيرادات',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $receivableAccount->id,
                'description' => 'إشعار ائتمان '.$creditNote->credit_note_number.' - تخفيض ذمم مدينة',
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'line_order' => 2,
            ],
        ];

        $invoiceLines = $this->liveEntries('invoice', (int) $creditNote->invoice_id)->flatMap->lines;
        // إشعار على فاتورة رُحّلت ضريبتها يعكس من الضريبة المستحقة بنفس النسبة
        $invoice = $creditNote->invoice;
        if ($invoice && (float) $invoice->tax_amount > 0) {
            $vatAccount = app(FinanceDocumentService::class)->systemAccount('vat_output', $tid)->id;
            $gross = (float) $invoice->total + (float) $invoice->retention_amount;
            if ($gross > 0 && ($invoice->progress_claim_id || $invoiceLines->contains('account_id', $vatAccount))) {
                $vat = round($amount * min((float) $invoice->tax_amount / $gross, 1), 2);
                $lines[0]['debit_amount'] = round($amount - $vat, 2);
                $lines[] = ['account_id' => $vatAccount, 'description' => 'إشعار ائتمان '.$creditNote->credit_note_number.' - عكس ضريبة', 'debit_amount' => $vat, 'credit_amount' => 0, 'line_order' => 3];
            }
        }

        $issueDate = $creditNote->issue_date ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($issueDate)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $issueDate,
            'description' => 'إشعار ائتمان '.$creditNote->credit_note_number,
            'narration' => 'قيد تلقائي من تطبيق إشعار الائتمان',
            'reference_type' => CreditNote::class,
            'reference_id' => $creditNote->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $creditNote->approved_by ?? $creditNote->created_by ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines, $invoiceLines->firstWhere('cost_center_id')?->cost_center_id
            ?? $this->costCenterFor($creditNote));
    }

    /**
     * Create journal entry from petty cash when reimbursed (صرف فعلي).
     * Debit: مصروفات عامة (5200), Credit: النقدية (1100).
     */
    public function createFromPettyCash(PettyCash $pettyCash): JournalEntry
    {
        $tid = $this->tenantIdFromModel($pettyCash);
        $expenseAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'expenses')
                ->where('account_code', 'like', '5200%');
        }, $tid);
        if (! $expenseAccount) {
            throw new \Exception('يجب إعداد حساب مصروفات عامة (5200) في دليل الحسابات');
        }

        $cashAccount = $this->cashAccountFor($tid, $pettyCash->payment_method, $pettyCash->bank_account_id, $pettyCash);

        $amount = $pettyCash->toEgp($pettyCash->amount);
        $lines = [
            [
                'account_id' => $expenseAccount->id,
                'description' => 'مصروف نثريات '.$pettyCash->expense_number.' - '.($pettyCash->description ?? ''),
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'cost_center_id' => CostCenter::idForProject($pettyCash->project_id) ?? $pettyCash->cost_center_id,
                'line_order' => 1,
            ],
            [
                'account_id' => $cashAccount->id,
                'description' => 'صرف نثريات '.$pettyCash->expense_number,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'line_order' => 2,
            ],
        ];

        $entryDate = $pettyCash->reimbursed_at ?? $pettyCash->expense_date ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($entryDate)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $entryDate,
            'description' => 'مصروف نثريات '.$pettyCash->expense_number,
            'narration' => 'قيد تلقائي من سداد مصروف النثريات',
            'reference_type' => 'petty_cash',
            'reference_id' => $pettyCash->id,
            'entry_type' => 'AutoExpense',
            'status' => 'draft',
            'created_by' => auth()->id() ?? $pettyCash->reimbursed_by ?? $pettyCash->created_by ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines);
    }

    /**
     * Create journal entry from salary advance when disbursed.
     * Debit: عهدة موظفين / سلف (1300), Credit: النقدية (1100).
     */
    public function createFromSalaryAdvance(SalaryAdvanceRequest $request): JournalEntry
    {
        $tid = $this->tenantIdFromModel($request) ?? $this->tenantIdFromModel($request->user);
        $custodyAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1300%');
        }, $tid);
        if (! $custodyAccount) {
            throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
        }

        $cashAccount = $this->cashAccountFor($tid, $request->payment_method, $request->bank_account_id, $request);

        $amount = (float) $request->amount;
        $userName = $request->user?->name ?? 'موظف';

        $lines = [
            [
                'account_id' => $custodyAccount->id,
                'description' => 'سلفة راتب - '.$userName.' (طلب #'.$request->id.')',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $cashAccount->id,
                'description' => 'صرف سلفة راتب - '.$userName,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'line_order' => 2,
            ],
        ];

        $entryDate = $request->disbursement_date ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($entryDate)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $entryDate,
            'description' => 'سلفة راتب - '.$userName,
            'narration' => 'قيد تلقائي من صرف السلفة',
            'reference_type' => 'salary_advance_request',
            'reference_id' => $request->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines);
    }

    /**
     * Create journal entry for salary advance repayment (استرداد سلفة).
     * Debit: النقدية (1100), Credit: عهدة موظفين (1300).
     */
    public function createFromSalaryAdvanceRepayment(SalaryAdvanceRequest $request, float $amount): JournalEntry
    {
        $tid = $this->tenantIdFromModel($request) ?? $this->tenantIdFromModel($request->user);
        $custodyAccount = $this->firstMatchingChartAccount(function (Builder $q) {
            $q->where('account_type', 'assets')
                ->where('account_code', 'like', '1300%');
        }, $tid);
        if (! $custodyAccount) {
            throw new \Exception('يجب إعداد حساب عهدة موظفين (1300) في دليل الحسابات');
        }

        $cashAccount = $this->cashAccountFor($tid, $request->payment_method, $request->bank_account_id, $request);

        $userName = $request->user?->name ?? 'موظف';

        $lines = [
            [
                'account_id' => $cashAccount->id,
                'description' => 'استرداد سلفة راتب - '.$userName.' (طلب #'.$request->id.')',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'line_order' => 1,
            ],
            [
                'account_id' => $custodyAccount->id,
                'description' => 'استرداد سلفة - '.$userName,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'line_order' => 2,
            ],
        ];

        $entryDate = now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::covering($entryDate)
            ->where('status', 'Open')
            ->first();

        return $this->createEntry([
            'entry_date' => $entryDate,
            'description' => 'استرداد سلفة راتب - '.$userName.' (مبلغ '.$amount.')',
            'narration' => 'قيد تلقائي من استرداد السلفة',
            'reference_type' => 'salary_advance_repayment',
            'reference_id' => $request->id,
            'entry_type' => 'Adjustment',
            'status' => 'draft',
            'created_by' => auth()->id() ?? 1,
            'fiscal_period_id' => $fiscalPeriod?->id,
        ], $lines);
    }
}
