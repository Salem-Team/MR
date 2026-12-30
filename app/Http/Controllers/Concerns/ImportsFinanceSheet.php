<?php

namespace App\Http\Controllers\Concerns;

use App\Exports\SimpleTableExport;
use App\Models\Finance\ChartOfAccount;
use App\Support\FinanceBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/** استيراد مستندات الحسابات: كل صف يمر على نفس قواعد الإدخال اليدوي ونفس تقييد الفرع. */
trait ImportsFinanceSheet
{
    use ImportsSheet;

    private function sheetTemplate(array $headings, array $rows, string $title, string $file)
    {
        return Excel::download(new SimpleTableExport($headings, $rows, $title), "{$file}.xlsx");
    }

    /** طلب بقيم الصف كأنه أُرسل من نموذج الإضافة؛ المقصور على فرعه لا يستورد لغيره. */
    private function sheetRowRequest(Request $request, array $data): Request
    {
        $row = Request::create($request->url(), 'POST', $data);
        $row->setUserResolver($request->getUserResolver());
        $row->setRouteResolver($request->getRouteResolver());
        if (($branch = FinanceBranch::lockedTo($request->user())) && FinanceBranch::foreignInput($row, $branch)) {
            throw ValidationException::withMessages(['file' => 'الصف تابع لفرع آخر، وصلاحيتك على فرعك فقط']);
        }

        return $row;
    }

    /** رقم السجل المطابق تماماً لأحد الأعمدة بالترتيب (الكود قبل الاسم). */
    private function sheetId(Builder $query, array $columns, mixed $value, string $label): ?int
    {
        if ($value === null) {
            return null;
        }
        foreach ($columns as $column) {
            $ids = $query->clone()->where($column, (string) $value)->limit(2)->pluck('id');
            if ($ids->count() === 1) {
                return (int) $ids[0];
            }
            if ($ids->count() > 1) {
                throw ValidationException::withMessages(['file' => "{$label} «{$value}» مكرر، استخدم الكود"]);
            }
        }
        throw ValidationException::withMessages(['file' => "{$label} «{$value}» غير موجود"]);
    }

    private function sheetAccountId(mixed $code): ?int
    {
        return $this->sheetId(ChartOfAccount::query()->forFinanceContext()->active()->postable(), ['account_code'], $code, 'الحساب');
    }

    private function sheetNumber(mixed $value): mixed
    {
        return is_string($value) ? str_replace(',', '', $value) : $value;
    }

    /** يقبل المفتاح أو تسميته العربية؛ غير ذلك يُترك لترفضه قواعد التحقق. */
    private function sheetKey(array $labels, mixed $value): mixed
    {
        return $value === null ? null : (array_search($value, $labels, true) ?: $value);
    }
}
