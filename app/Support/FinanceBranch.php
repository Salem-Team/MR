<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Finance\BankAccount;
use App\Models\Finance\CostCenter;
use App\Models\User;
use App\Services\Finance\VoucherService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** فرع القيود والتقارير المالية: من أين يأتي، ومن يرى أي فرع. */
class FinanceBranch
{
    private const SESSION = 'finance_branch_id';

    /** مراجع القيود المخزنة باسم مختصر. */
    private const REFERENCES = [
        'invoice' => \App\Models\Finance\Invoice::class,
        'payment' => \App\Models\Finance\Payment::class,
        'expense' => \App\Models\Finance\Expense::class,
        'expense_payment' => \App\Models\Finance\Expense::class,
        'client_file_invoice_payment' => \App\Models\ClientFileInvoicePayment::class,
        'salary' => \App\Models\Salary::class,
        'salary_advance_request' => \App\Models\SalaryAdvanceRequest::class,
        'salary_advance_repayment' => \App\Models\SalaryAdvanceRequest::class,
        'petty_cash' => \App\Models\Finance\PettyCash::class,
        'trip' => \App\Models\Trip::class,
        'supplier_payment' => \App\Models\SupplierPayment::class,
        'supplier_invoice' => \App\Models\Finance\SupplierInvoice::class,
        'progress_claim' => \App\Models\Finance\ProgressClaim::class,
        'progress_claim_retention' => \App\Models\Finance\ProgressClaim::class,
        'liability' => \App\Models\Finance\Liability::class,
        'liability_payment' => \App\Models\Finance\LiabilityPayment::class,
        'cheque' => \App\Models\Finance\Cheque::class,
    ];

    /** أعمدة تربط المستند بفرع: [العمود => الجدول الذي فيه الفرع]. */
    private const LINKS = [
        'project_id' => 'projects', 'client_id' => 'clients', 'bank_account_id' => 'bank_accounts',
        'from_bank_account_id' => 'bank_accounts', 'to_bank_account_id' => 'bank_accounts',
        'employee_id' => 'users', 'user_id' => 'users', 'created_by' => 'users',
    ];

    /** حقول النماذج التي تنسب المستند لفرع. */
    private const INPUTS = [
        'project_id' => \App\Models\Project::class, 'client_id' => \App\Models\Client::class, 'cost_center_id' => CostCenter::class,
        'bank_account_id' => BankAccount::class, 'from_bank_account_id' => BankAccount::class, 'to_bank_account_id' => BankAccount::class,
        'invoice_id' => \App\Models\Finance\Invoice::class, 'contract_id' => \App\Models\Contract::class, 'custody_id' => \App\Models\Custody::class,
        'supply_order_id' => \App\Models\SupplyOrder::class,
    ];

    /** مستندات تظهر قوائمها وأعدادها للمقصور على فرع من فرعه فقط. */
    private const SCOPED = [
        \App\Models\Finance\Invoice::class, \App\Models\Finance\Payment::class, \App\Models\Finance\Expense::class, \App\Models\Finance\CreditNote::class,
        \App\Models\Finance\PriceQuote::class, \App\Models\Finance\GovernmentInvoice::class, \App\Models\Finance\PettyCash::class, \App\Models\Finance\JournalEntry::class,
        \App\Models\Finance\Voucher::class, BankAccount::class, \App\Models\Finance\Cheque::class, \App\Models\Finance\CashTransfer::class, \App\Models\SupplierPayment::class,
        \App\Models\Finance\SupplierInvoice::class, \App\Models\Finance\Liability::class, \App\Models\Finance\ProgressClaim::class, \App\Models\Finance\BankInstrument::class,
        CostCenter::class, \App\Models\Project::class, \App\Models\Client::class, Branch::class,
    ];

    private static ?int $viewing = null;

    /** @var array<string, string[]> */
    private static array $columns = [];

    // ─── الصلاحيات والاختيار ──────────────────────────────────────

    /** المستخدم المرتبط بفرع ولا يملك «بيانات كل الفروع» مقصور على فرعه. */
    public static function lockedTo(?User $user): ?int
    {
        return $user?->branch_id && ($user->isBranchManager() || ! $user->can('finance.branches.view_all')) ? (int) $user->branch_id : null;
    }

    /** ينفّذ الطلب وكل قوائم المستندات مقصورة على الفرع. */
    public static function viewing(int $branchId, \Closure $work): mixed
    {
        foreach (self::SCOPED as $model) {
            $model::addGlobalScope('finance_branch', fn (Builder $q) => self::limit($q, self::$viewing));
        }
        self::$viewing = $branchId;
        try {
            return $work();
        } finally {
            self::$viewing = null;
        }
    }

    /** الفرع المعروض: المقصور على فرع يراه وحده، وغيره ما اختاره (null = كل الفروع). */
    public static function current(Request $request): ?int
    {
        if ($locked = self::lockedTo($request->user())) {
            return $locked;
        }
        if ($request->has('branch_id') && $request->hasSession()) {
            $id = (int) $request->query('branch_id');
            $request->session()->put(self::SESSION, Branch::whereKey($id)->exists() ? $id : null);
        }

        return $request->hasSession() ? $request->session()->get(self::SESSION) : null;
    }

    /** بيانات قائمة اختيار الفرع في الواجهة؛ null لشركة بلا فروع. */
    public static function picker(Request $request): ?array
    {
        $locked = self::lockedTo($request->user());
        $options = Branch::query()->when($locked, fn ($q) => $q->whereKey($locked))->orderBy('name')->get(['id', 'name']);

        return $options->isEmpty() ? null : ['selected' => self::current($request), 'locked' => (bool) $locked, 'options' => $options];
    }

    /** مستندات الفرع: بفرعها المباشر أو مشروعها أو عميلها أو بنكها أو منشئها. */
    public static function limit(Builder $query, ?int $branchId): Builder
    {
        if (! $branchId) {
            return $query;
        }
        $table = $query->getModel()->getTable();
        if ($table === 'branches') {
            return $query->whereKey($branchId);
        }
        if ($table === 'vouchers') { // السند لا يخزن إلا رقمه: فرعه من حركته
            return $query->where(function ($q) use ($branchId) {
                foreach (VoucherService::SOURCES as $type => [$class]) {
                    $q->orWhere(fn ($w) => $w->where('source_type', $type)->whereIn('source_id', self::limit($class::withoutGlobalScopes(), $branchId)->select('id')));
                }
            });
        }
        $columns = self::$columns[$table] ??= Schema::getColumnListing($table);

        return $query->where(function ($q) use ($table, $columns, $branchId) {
            if (in_array('branch_id', $columns, true)) {
                $q->where("$table.branch_id", $branchId);
                if ($table === 'journal_entries') {
                    $q->orWhereIn("$table.id", DB::table('journal_entry_lines')->where('branch_id', $branchId)->select('journal_entry_id'));
                }
                if ($table === 'chart_of_accounts') { // بلا فرع = مشترك بين كل الفروع
                    $q->orWhereNull("$table.branch_id");
                }

                return;
            }
            foreach (array_intersect_key(self::LINKS, array_flip($columns)) as $column => $source) {
                $q->orWhereIn("$table.$column", DB::table($source)->where('branch_id', $branchId)->select('id'));
            }
        });
    }

    /** أول حقل في الطلب يشير لفرع آخر. ما لا فرع له، وما كان على المستند أصلاً ولم يتغير، مقبول. */
    public static function foreignInput(Request $request, int $branchId): ?string
    {
        $documents = array_filter($request->route()->parameters(), fn ($p) => $p instanceof Model);
        foreach (Arr::dot($request->all()) as $path => $id) {
            if (! is_numeric($id) || (int) $id <= 0) {
                continue;
            }
            $key = Arr::last(explode('.', (string) $path));
            $foreign = match (true) {
                $key === 'branch_id' => (int) $id !== $branchId,
                $key === 'source_id' => self::isForeign(self::REFERENCES[$request->input('type')] ?? null, (int) $id, $branchId),
                in_array($key, ['account_id', 'offset_account_id'], true) => ! in_array(self::ofAccount((int) $id), [null, $branchId], true),
                default => self::isForeign(self::INPUTS[$key] ?? null, (int) $id, $branchId),
            };
            if ($foreign && ! Arr::first($documents, fn (Model $d) => (int) $d->getAttribute($key) === (int) $id)) {
                return (string) $path;
            }
        }

        return null;
    }

    private static function isForeign(?string $class, int $id, int $branchId): bool
    {
        $row = $class ? $class::find($id) : null;

        return ! in_array(self::of($row), [null, $branchId], true) && ! self::limit($class::query()->whereKey($id), $branchId)->exists();
    }

    // ─── فرع القيد ────────────────────────────────────────────────

    /** فرع قيد جديد: مركز التكلفة ثم المستند ثم من أنشأه. */
    public static function forEntry(array $data, ?int $costCenterId): ?int
    {
        $type = $data['reference_type'] ?? null;
        $class = self::REFERENCES[$type] ?? $type;
        $source = $class && is_subclass_of($class, Model::class) ? $class::withoutGlobalScopes()->find($data['reference_id'] ?? null) : null;

        return self::ofCenter($costCenterId) ?? self::of($source) ?? self::ofRow('users', $data['created_by'] ?? null);
    }

    /** فرع المستند: المسجل عليه، ثم مشروعه، ثم عميله، ثم موظفه، ثم منشئه. */
    public static function of(?Model $source): ?int
    {
        if (! $source) {
            return null;
        }
        $a = $source->getAttributes();
        $invoice = isset($a['invoice_id']) && empty($a['client_id']) ? DB::table('invoices')->where('id', $a['invoice_id'])->first(['project_id', 'client_id']) : null;

        return ($a['branch_id'] ?? null)
            ?? self::ofCenter($a['cost_center_id'] ?? null)
            ?? self::ofRow('projects', $a['project_id'] ?? $invoice?->project_id)
            ?? self::ofRow('clients', $a['client_id'] ?? $invoice?->client_id)
            ?? self::ofRow('client_files', $a['client_file_id'] ?? null)
            ?? self::ofRow('custodies', $a['custody_id'] ?? null)
            ?? self::ofRow('users', $a['employee_id'] ?? $a['user_id'] ?? null)
            ?? self::ofRow('users', $a['created_by'] ?? null);
    }

    /** فرع سطر القيد: فرع الحساب (أو خزينته أو بنكه)، ثم مركز التكلفة، ثم فرع القيد. */
    public static function forLine(int $accountId, ?int $costCenterId, ?int $entryBranchId): ?int
    {
        return self::ofAccount($accountId) ?? self::ofCenter($costCenterId) ?? $entryBranchId;
    }

    /** فرع حساب الدليل المربوط بخزينة أو بنك؛ حساب يشترك فيه أكثر من فرع لا يُنسب لأحدها. */
    public static function ofMoneyAccount(int $accountId): ?int
    {
        $branches = BankAccount::withoutGlobalScopes()->whereNull('deleted_at')->where('account_id', $accountId)->distinct()->pluck('branch_id');

        return $branches->count() === 1 ? $branches[0] : null;
    }

    /** فرع الحساب: خزينته أو بنكه، وإلا المخصص له في الدليل. */
    public static function ofAccount(int $accountId): ?int
    {
        return self::ofMoneyAccount($accountId) ?? self::ofRow('chart_of_accounts', $accountId);
    }

    /** ofAccount لكل الدليل في استعلامين: [الحساب => الفرع]. */
    public static function ofAccounts(): array
    {
        $money = BankAccount::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('account_id')->get(['account_id', 'branch_id'])->groupBy('account_id')
            ->map(fn ($rows) => $rows->pluck('branch_id')->unique()->count() === 1 ? $rows[0]->branch_id : null)->filter();

        return $money->all() + DB::table('chart_of_accounts')->whereNotNull('branch_id')->pluck('branch_id', 'id')->all();
    }

    /** نقدية الفرع: خزينته النشطة الوحيدة، وإلا null فتُستخدم النقدية الرئيسية. */
    public static function treasuryAccount(?int $branchId): ?\App\Models\Finance\ChartOfAccount
    {
        if (! $branchId) {
            return null;
        }
        $treasuries = BankAccount::with('account')->where('kind', 'cash')->where('status', 'active')->where('branch_id', $branchId)->whereNotNull('account_id')->limit(2)->get();

        return $treasuries->count() === 1 ? $treasuries[0]->account : null;
    }

    private static function ofCenter(?int $id): ?int
    {
        return $id ? CostCenter::withoutGlobalScopes()->whereKey($id)->value('branch_id') : null;
    }

    private static function ofRow(string $table, mixed $id): ?int
    {
        return $id ? DB::table($table)->where('id', $id)->value('branch_id') : null;
    }
}
