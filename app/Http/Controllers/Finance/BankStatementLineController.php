<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\ImportsSheet;
use App\Http\Controllers\Controller;
use App\Models\Finance\BankStatementLine;
use App\Models\Finance\Reconciliation;
use App\Services\Finance\BankMatchingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class BankStatementLineController extends Controller
{
    use ImportsSheet;

    public function __construct(private BankMatchingService $matching) {}

    public function store(Request $request, Reconciliation $reconciliation): RedirectResponse
    {
        $this->guard($reconciliation);
        $data = $request->validateForm([
            'line_date' => 'required|date',
            'description' => 'nullable|string|max:500',
            'reference' => 'nullable|string|max:100',
            'amount' => 'required|numeric|not_in:0',
        ]);
        BankStatementLine::create($data + ['reconciliation_id' => $reconciliation->id]);

        return back()->with('success', 'تم إضافة سطر الكشف.');
    }

    /** الأعمدة: التاريخ، البيان، المرجع، إيداع، سحب. */
    public function import(Request $request, Reconciliation $reconciliation)
    {
        $this->guard($reconciliation);

        return $this->importSheet($request, 5, fn (array $lines, array &$errors) => $this->eachRow($lines, $errors, function (array $r) use ($reconciliation) {
            [$date, $description, $reference, $in, $out] = $r;
            $number = fn ($v) => is_string($v) ? str_replace(',', '', $v) : $v;
            $row = Validator::make(
                ['date' => $this->sheetDate($date), 'in' => $number($in), 'out' => $number($out)],
                ['date' => 'required|date', 'in' => 'nullable|numeric|min:0', 'out' => 'nullable|numeric|min:0'],
                [],
                ['date' => 'التاريخ', 'in' => 'إيداع', 'out' => 'سحب'],
            )->validate();
            $amount = round((float) $row['in'] - (float) $row['out'], 2);
            if ($amount == 0.0) {
                throw ValidationException::withMessages(['in' => 'أدخل مبلغ إيداع أو سحب']);
            }
            BankStatementLine::create([
                'reconciliation_id' => $reconciliation->id,
                'line_date' => $row['date'],
                'description' => mb_substr((string) $description, 0, 500) ?: null,
                'reference' => mb_substr((string) $reference, 0, 100) ?: null,
                'amount' => $amount,
            ]);
        }));
    }

    public function autoMatch(Reconciliation $reconciliation): RedirectResponse
    {
        $this->guard($reconciliation);
        $count = $this->matching->autoMatch($reconciliation);

        return back()->with('success', "تمت مطابقة {$count} سطر.");
    }

    public function match(Request $request, Reconciliation $reconciliation, BankStatementLine $line): RedirectResponse
    {
        $this->guard($reconciliation, $line);
        $id = (int) $request->validateForm(['journal_entry_line_id' => 'required|integer'])['journal_entry_line_id'];
        // المتاح فقط: حركة غير مطابقة على حساب هذا البنك
        if (! $this->matching->unmatchedMovements($reconciliation)->contains('id', $id)) {
            return back()->withErrors(['journal_entry_line_id' => 'الحركة غير متاحة للمطابقة.']);
        }
        $line->update(['journal_entry_line_id' => $id]);

        return back()->with('success', 'تمت المطابقة.');
    }

    public function unmatch(Reconciliation $reconciliation, BankStatementLine $line): RedirectResponse
    {
        $this->guard($reconciliation, $line);
        $line->update(['journal_entry_line_id' => null]);

        return back()->with('success', 'تم فك المطابقة.');
    }

    public function destroy(Reconciliation $reconciliation, BankStatementLine $line): RedirectResponse
    {
        $this->guard($reconciliation, $line);
        $line->delete();

        return back()->with('success', 'تم حذف السطر.');
    }

    private function guard(Reconciliation $reconciliation, ?BankStatementLine $line = null): void
    {
        $this->authorize('finance.reconciliations.create');
        abort_if($line && (int) $line->reconciliation_id !== (int) $reconciliation->id, 404);
        if ($reconciliation->status === 'Reconciled' || ! $this->matching->accountId($reconciliation)) {
            throw ValidationException::withMessages(['error' => 'التسوية معتمدة أو الحساب البنكي غير مربوط بحساب في دليل الحسابات.']);
        }
    }

    /** خلية التاريخ: رقم إكسل، أو يوم/شهر/سنة، أو صيغة قياسية. */
    private function sheetDate(mixed $value): mixed
    {
        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        if (is_string($value) && preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $value)) {
            return Carbon::createFromFormat('d/m/Y', $value)->toDateString();
        }

        return $value;
    }
}
