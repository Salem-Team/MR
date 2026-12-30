<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Exports\CsvFormulaSafe;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ImportsSheet
{
    /** يقرأ ملف Excel ويمرر الصفوف غير الفارغة [رقم الصف => خلايا] للمعالج داخل معاملة واحدة؛ أي خطأ يلغي الكل. */
    private function importSheet(Request $request, int $width, callable $handle, array $headings = [])
    {
        // CSV العربي يُكتشف محتواه text/plain، فنقبل txt ونقيّد الامتداد
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'extensions:xlsx,xls,csv', 'max:10240']]);
        try {
            $rows = Excel::toArray(new class implements ToArray
            {
                public function array(array $array): void {}
            }, $request->file('file'))[0] ?? [];
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'الملف غير صالح أو تالف']);
        }
        if (count($rows) - 1 > 500) {
            throw ValidationException::withMessages(['file' => 'الحد الأقصى للاستيراد '.'500 صف في الملف الواحد']);
        }
        $head = array_shift($rows) ?? []; // سطر العناوين
        // عند تمرير العناوين: ملف بأعمدة مختلفة يُرفض بدل أن يكتب بيانات في غير مكانها
        if ($headings && array_map(fn ($v) => trim((string) $v), array_slice($head, 0, count($headings))) !== $headings) {
            throw ValidationException::withMessages(['file' => 'أعمدة الملف لا تطابق النموذج. نزّل نموذج الاستيراد واستخدم نفس الأعمدة.']);
        }

        $lines = [];
        foreach ($rows as $i => $r) {
            $r = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_pad($r, $width, null));
            if (collect($r)->contains(fn ($v) => $v !== null)) {
                $lines[$i + 2] = $r;
            }
        }

        $errors = [];
        $count = 0;
        DB::transaction(function () use ($lines, $handle, &$errors, &$count) {
            $count = $handle($lines, $errors);
            if ($count === 0 && ! $errors) {
                $errors[] = 'الملف لا يحتوي على صفوف';
            }
            if ($errors) {
                $shown = array_slice($errors, 0, 20);
                if (count($errors) > 20) {
                    $shown[] = 'و '.(count($errors) - 20).' أخطاء أخرى';
                }
                throw ValidationException::withMessages(['file' => implode("\n", $shown)]);
            }
        });

        return back()->with('success', "تم استيراد {$count} صف");
    }

    /** ينفذ المعالج لكل صف ويجمع أخطاء التحقق مع رقم الصف؛ يعيد عدد الصفوف الناجحة. */
    private function eachRow(array $lines, array &$errors, callable $fn): int
    {
        $count = 0;
        foreach ($lines as $line => $r) {
            try {
                $fn($r, $line);
                $count++;
            } catch (ValidationException $e) {
                $errors[] = "الصف {$line}: ".collect($e->errors())->flatten()->first();
            }
        }

        return $count;
    }

    private function safeExportRow(array $row): array
    {
        return array_map(fn ($v) => is_string($v) ? CsvFormulaSafe::neutralize($v) : $v, $row);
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
