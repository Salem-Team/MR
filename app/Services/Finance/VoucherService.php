<?php

namespace App\Services\Finance;

use App\Models\Finance\AccountAnalysis;
use App\Models\ClientFileInvoicePayment;
use App\Models\Custody;
use App\Models\CustodyRenewal;
use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Liability;
use App\Models\Finance\LiabilityPayment;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\Voucher;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** إصدار السندات من الحركات المالية وقراءة بياناتها منها. */
class VoucherService
{
    /** source_type (نفس reference_type في القيود) => [النموذج، نوع السند] */
    public const SOURCES = [
        'payment' => [Payment::class, 'receipt'],
        'client_file_invoice_payment' => [ClientFileInvoicePayment::class, 'receipt'],
        'expense' => [Expense::class, 'payment'],
        'supplier_payment' => [SupplierPayment::class, 'payment'],
        'liability_payment' => [LiabilityPayment::class, 'payment'],
        'custody' => [Custody::class, 'payment'],
        'custody_renewal' => [CustodyRenewal::class, 'payment'],
        'salary' => [Salary::class, 'payment'],
        'salary_advance_request' => [SalaryAdvanceRequest::class, 'payment'],
        'petty_cash' => [PettyCash::class, 'payment'],
        // النوع من اتجاه الحركة نفسها
        'cheque' => [Cheque::class, null],
        'bank_instrument' => [BankInstrumentMovement::class, null],
    ];

    /** تكشف رواتب الموظفين: لا تظهر إلا لمن يرى كل الرواتب. */
    public const SALARY_SOURCES = ['salary', 'salary_advance_request'];

    public static function register(): void
    {
        foreach (self::SOURCES as $key => [$class]) {
            $class::saved(fn (Model $source) => self::issue($key, $source));
        }
    }

    /** هل خرج/دخل المال فعلاً؟ */
    private static function moved(Model $m): bool
    {
        return match (true) {
            $m instanceof Payment => $m->status === 'completed',
            // مصروف المورد المعتمد ذمة فقط: لا سند صرف قبل السداد
            $m instanceof Expense => $m->status === 'paid' || ($m->status === 'approved' && ! $m->supplier_id),
            $m instanceof Custody => in_array($m->status, ['approved', 'closed', 'settled'], true),
            $m instanceof Salary => $m->status === 'paid',
            $m instanceof SalaryAdvanceRequest => in_array($m->status, ['disbursed', 'repaid'], true),
            $m instanceof PettyCash => $m->status === 'reimbursed',
            $m instanceof CustodyRenewal => (float) $m->amount_added > 0,
            // شيك العميل والمورد سنده من دفعته؛ هنا الشيك العام وحده
            $m instanceof Cheque => in_array($m->status, ['collected', 'cleared'], true) && ! $m->client_id && ! $m->supplier_id,
            // المصادرة من غطاء محجوز سلفاً، والتعديل سجل فقط: لا مال يتحرك فيهما
            $m instanceof BankInstrumentMovement => $m->posted_on && ! in_array($m->type, ['forfeit', 'amendment'], true),
            default => true,
        };
    }

    public static function issue(string $key, Model $source): ?Voucher
    {
        if (! self::moved($source)) {
            return null;
        }

        $find = fn () => Voucher::withoutGlobalScopes()->where('source_type', $key)->where('source_id', $source->getKey())->first();
        if ($existing = $find()) {
            return $existing;
        }

        $type = self::SOURCES[$key][1] ?? match (true) {
            $source instanceof Cheque => $source->direction === 'incoming' ? 'receipt' : 'payment',
            default => in_array($source->type, ['drawdown', 'cover_release'], true) ? 'receipt' : 'payment',
        };
        $tenant = $source->getAttribute('tenant_id')
            ?? ($source instanceof CustodyRenewal ? Custody::withoutGlobalScopes()->whereKey($source->custody_id)->value('tenant_id') : null);

        try {
            return DB::transaction(function () use ($type, $key, $source, $tenant) {
                DB::table('voucher_counters')->where('type', $type)->increment('last'); // يقفل الصف حتى نهاية المعاملة

                return Voucher::create([
                    'tenant_id' => $tenant,
                    'type' => $type,
                    'number' => DB::table('voucher_counters')->where('type', $type)->value('last'),
                    'source_type' => $key,
                    'source_id' => $source->getKey(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $find(); // سبقنا طلب متزامن لنفس الحركة
        }
    }

    /** الحركات السابقة على إنشاء السندات، مرقّمة بترتيب تسجيلها. */
    public static function backfill(): void
    {
        $rows = collect();
        foreach (self::SOURCES as $key => [$class]) {
            if (! Schema::hasTable((new $class)->getTable())) {
                continue; // مصدر أُضيف بعد السندات: جدوله لم يُنشأ بعد وقت ترحيلها
            }
            $query = $class::withoutGlobalScopes();
            if (method_exists($class, 'bootSoftDeletes')) {
                $query->whereNull((new $class)->getQualifiedDeletedAtColumn());
            }
            foreach ($query->lazyById() as $source) {
                $rows->push([(string) $source->created_at, $key, $source]);
            }
        }
        $rows->sortBy(0)->each(fn ($row) => self::issue($row[1], $row[2]));
    }

    /** بيانات السند من الحركة نفسها؛ الحركة المحذوفة أو المتراجع عنها تبقي رقمها «ملغى». */
    public static function describe(Voucher $voucher): array
    {
        $class = self::SOURCES[$voucher->source_type][0];
        $m = $class::withoutGlobalScopes()->find($voucher->source_id);

        $data = [
            'id' => $voucher->id, 'code' => $voucher->code, 'type' => $voucher->type, 'type_label' => Voucher::TYPES[$voucher->type],
            'book_number' => $voucher->book_number, 'cancelled' => ! $m || ! self::moved($m) || (method_exists($m, 'trashed') && $m->trashed()),
            'date' => null, 'party' => null, 'amount' => 0.0, 'currency' => 'EGP', 'reason' => null, 'method' => null,
        ];
        if (! $m) {
            return $data;
        }

        $user = fn ($id) => \App\Models\User::withoutGlobalScopes()->whereKey($id)->value('name');
        [$date, $party, $amount, $reason] = match ($voucher->source_type) {
            'payment' => [$m->payment_date, $m->client_name, $m->amount, $m->description ?: trim('دفعة '.($m->invoice_number ? 'على فاتورة '.$m->invoice_number : ''))],
            'client_file_invoice_payment' => [
                $m->payment_date,
                $m->clientFile()->withoutGlobalScopes()->first()?->client()->withoutGlobalScopes()->value('name'),
                $m->amount,
                $m->notes ?: 'دفعة على فاتورة '.$m->invoice()->withoutGlobalScopes()->value('invoice_number'),
            ],
            'expense' => [$m->expense_date, null, $m->amount, $m->description],
            'supplier_payment' => [$m->payment_date, $m->supplier()->withoutGlobalScopes()->value('name'), $m->amount, $m->notes ?: 'سداد مورد'],
            'liability_payment' => [$m->payment_date, $m->liability()->withoutGlobalScopes()->value('party'), $m->amount, $m->liability()->withoutGlobalScopes()->value('description')],
            'custody' => [
                $m->given_at ?? $m->admin_approved_at ?? $m->created_at,
                $user($m->employee_id),
                (float) $m->amount - (float) CustodyRenewal::where('custody_id', $m->id)->sum('amount_added'),
                'تسليم عهدة '.$m->code,
            ],
            'custody_renewal' => [
                $m->renewed_at,
                $user(Custody::withoutGlobalScopes()->whereKey($m->custody_id)->value('employee_id')),
                $m->amount_added,
                'تجديد عهدة '.Custody::withoutGlobalScopes()->whereKey($m->custody_id)->value('code'),
            ],
            'salary' => [$m->payment_date, $user($m->user_id), $m->net_salary, 'راتب'.($m->month ? ' شهر '.$m->month.'/'.$m->year : '')],
            'salary_advance_request' => [$m->disbursement_date, $user($m->user_id), $m->amount, 'سلفة راتب'],
            'petty_cash' => [$m->reimbursed_at, $m->employee_name, $m->amount, $m->description],
            'cheque' => [$m->settled_at, $m->party_name, $m->amount, 'شيك '.Cheque::DIRECTIONS[$m->direction].' رقم '.$m->number.($m->notes ? ' - '.$m->notes : '')],
            'bank_instrument' => (function () use ($m) {
                $doc = BankInstrument::withoutGlobalScopes()->find($m->bank_instrument_id);

                return [
                    $m->posted_on, $doc?->beneficiary ?: $doc?->bank_name, round($m->amount * $m->exchange_rate, 2),
                    BankInstrument::KINDS[$doc->kind]['movements'][$m->type].' - '.$doc->number,
                ];
            })(),
        };

        $method = match (true) {
            $m instanceof CustodyRenewal => null,
            $m instanceof Cheque => 'cheque',
            $m instanceof BankInstrumentMovement => 'bank_transfer',
            default => $m->payment_method,
        };
        $bank = $m->getAttribute('bank_account_id') ? $m->bankAccount()->withoutGlobalScopes()->first() : null;

        // الحساب ومركز التكلفة من القيد المرحّل: المدين في الصرف، الدائن في القبض
        $lines = JournalEntry::withoutGlobalScopes()->where('reference_type', $voucher->source_type)->where('reference_id', $m->getKey())
            ->latest('id')->first()?->lines()->with(['account' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('line_order')->get();
        $side = $voucher->type === 'payment' ? 'debit_amount' : 'credit_amount';
        $line = $lines?->first(fn ($l) => (float) $l->{$side} > 0);
        $centerId = $line?->cost_center_id ?? $m->getAttribute('cost_center_id') ?? CostCenter::idForProject($m->getAttribute('project_id'));
        $center = $centerId ? CostCenter::withoutGlobalScopes()->find($centerId) : null;

        return array_merge($data, [
            'date' => $date ? \Carbon\Carbon::parse($date)->format('Y-m-d') : null,
            'party' => $party,
            'amount' => (float) $amount,
            'currency' => $m->getAttribute('currency') ?: 'EGP',
            'reason' => $reason,
            'method' => $method,
            'account_code' => $line?->account?->account_code,
            'account_name' => $line?->account?->account_name,
            'bank_account' => $bank ? trim($bank->account_name.' - '.$bank->account_number, ' -') : null,
            'cost_center' => $center ? $center->code.' - '.$center->name : null,
            'analysis' => $line?->analysis_id
                ? AccountAnalysis::withoutGlobalScopes()->with(['parent' => fn ($q) => $q->withoutGlobalScopes()])->find($line->analysis_id)?->label
                : null,
        ]);
    }

    /** البحث بالرقم ورقم الدفتر واسم الطرف أو البيان في الحركة نفسها. */
    public static function search(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';
        $byUser = fn ($q, string $column) => $q->whereIn($column, \App\Models\User::withoutGlobalScopes()->where('name', 'like', $like)->select('id'));
        $matches = [
            'payment' => fn ($q) => $q->where('client_name', 'like', $like)->orWhere('payment_number', 'like', $like)->orWhere('description', 'like', $like),
            'client_file_invoice_payment' => fn ($q) => $q->where('payment_number', 'like', $like)->orWhereIn('client_file_id',
                \App\Models\ClientFile::withoutGlobalScopes()->whereIn('client_id', \App\Models\Client::withoutGlobalScopes()->where('name', 'like', $like)->select('id'))->select('id')),
            'expense' => fn ($q) => $q->where('description', 'like', $like)->orWhere('expense_number', 'like', $like),
            'supplier_payment' => fn ($q) => $q->whereIn('supplier_id', \App\Models\Supplier::withoutGlobalScopes()->where('name', 'like', $like)->select('id')),
            'liability_payment' => fn ($q) => $q->whereIn('liability_id', Liability::withoutGlobalScopes()->where('party', 'like', $like)->orWhere('description', 'like', $like)->select('id')),
            'custody' => fn ($q) => $byUser($q, 'employee_id')->orWhere('code', 'like', $like),
            'custody_renewal' => fn ($q) => $q->whereIn('custody_id', $byUser(Custody::withoutGlobalScopes(), 'employee_id')->select('id')),
            'salary' => fn ($q) => $byUser($q, 'user_id'),
            'salary_advance_request' => fn ($q) => $byUser($q, 'user_id'),
            'petty_cash' => fn ($q) => $q->where('employee_name', 'like', $like)->orWhere('description', 'like', $like),
            'cheque' => fn ($q) => $q->where('party_name', 'like', $like)->orWhere('number', 'like', $like),
            'bank_instrument' => fn ($q) => $q->whereIn('bank_instrument_id', BankInstrument::withoutGlobalScopes()
                ->where('number', 'like', $like)->orWhere('bank_name', 'like', $like)->orWhere('beneficiary', 'like', $like)->select('id')),
        ];
        $number = preg_match('/^(?:[RP]V-)?0*(\d+)$/i', $term, $found) ? (int) $found[1] : null;

        $query->where(function ($w) use ($matches, $like, $number) {
            $w->where('book_number', 'like', $like);
            if ($number !== null) {
                $w->orWhere('number', $number);
            }
            foreach ($matches as $key => $match) {
                $class = self::SOURCES[$key][0];
                $ids = $class::withoutGlobalScopes()->where($match)->select('id');
                $w->orWhere(fn ($o) => $o->where('source_type', $key)->whereIn('source_id', $ids));
            }
        });
    }
}
