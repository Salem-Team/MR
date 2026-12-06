<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مستندات الموظفين (بطاقة، جواز، عقد...) — تخزين على القرص الخاص (private)
 * والتقديم حصرياً عبر مسارات مصرّح بها، لأن هذه ملفات حساسة.
 */
class EmployeeDocumentController extends Controller
{
    private const STORAGE_DISK = 'local';

    private const STORAGE_DIR = 'employees/documents';

    /**
     * مدير فرع: لا يصل لمستندات موظف خارج فرعه.
     */
    private function assertMayAccessEmployee(Request $request, User $employee): void
    {
        $auth = $request->user();
        if ($auth && $auth->shouldScopeQueriesToBranch()) {
            if ((int) ($employee->branch_id ?? 0) !== (int) $auth->branch_id) {
                abort(403, 'لا يمكنك الوصول إلى موظف خارج فرعك.');
            }
        }
    }

    private function assertDocumentBelongsToEmployee(EmployeeDocument $document, User $employee): void
    {
        if ((int) $document->user_id !== (int) $employee->id) {
            abort(403, 'المستند لا ينتمي لهذا الموظف.');
        }
    }

    public function store(Request $request, User $employee): RedirectResponse
    {
        $this->authorize('hr.employees.edit');
        $this->assertMayAccessEmployee($request, $employee);

        $validated = $request->validateForm([
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', EmployeeDocument::ALLOWED_EXTENSIONS),
                'max:'.EmployeeDocument::MAX_FILE_KB,
            ],
            'document_type' => ['required', 'string', 'in:'.implode(',', array_keys(EmployeeDocument::TYPES))],
            'name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $file = $request->file('file');
        $originalFilename = $file->getClientOriginalName();
        $filename = time().'_'.Str::random(12).'.'.strtolower($file->getClientOriginalExtension());
        $filePath = $file->storeAs(self::STORAGE_DIR.'/'.$employee->id, $filename, self::STORAGE_DISK);

        $document = EmployeeDocument::create([
            'user_id' => $employee->id,
            'document_type' => $validated['document_type'],
            'name' => trim((string) ($validated['name'] ?? '')) ?: $originalFilename,
            'filename' => $filename,
            'original_filename' => $originalFilename,
            'file_path' => $filePath,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => $request->user()->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditService::log(
            'employee_document',
            $document->id,
            'uploaded',
            null,
            ['employee_id' => $employee->id, 'type' => $document->document_type, 'name' => $document->name],
            'رفع مستند «'.$document->name.'» ('.$document->type_label.') للموظف «'.$employee->name.'»'
        );

        return redirect()
            ->back()
            ->with('success', 'تم رفع المستند بنجاح');
    }

    /**
     * معاينة المستند داخل المتصفح (صور وPDF).
     */
    public function view(Request $request, User $employee, EmployeeDocument $document): StreamedResponse
    {
        $this->authorize('hr.employees.view');
        $this->assertMayAccessEmployee($request, $employee);
        $this->assertDocumentBelongsToEmployee($document, $employee);

        abort_unless(Storage::disk(self::STORAGE_DISK)->exists($document->file_path), 404, 'الملف غير موجود.');

        return Storage::disk(self::STORAGE_DISK)->response(
            $document->file_path,
            $document->original_filename,
            ['Content-Type' => $document->mime_type],
        );
    }

    public function download(Request $request, User $employee, EmployeeDocument $document): StreamedResponse
    {
        $this->authorize('hr.employees.view');
        $this->assertMayAccessEmployee($request, $employee);
        $this->assertDocumentBelongsToEmployee($document, $employee);

        abort_unless(Storage::disk(self::STORAGE_DISK)->exists($document->file_path), 404, 'الملف غير موجود.');

        return Storage::disk(self::STORAGE_DISK)->download($document->file_path, $document->original_filename);
    }

    public function destroy(Request $request, User $employee, EmployeeDocument $document): RedirectResponse
    {
        $this->authorize('hr.employees.edit');
        $this->assertMayAccessEmployee($request, $employee);
        $this->assertDocumentBelongsToEmployee($document, $employee);

        if (Storage::disk(self::STORAGE_DISK)->exists($document->file_path)) {
            Storage::disk(self::STORAGE_DISK)->delete($document->file_path);
        }

        $name = $document->name;
        $type = $document->type_label;
        $document->delete();

        AuditService::log(
            'employee_document',
            $document->id,
            'deleted',
            ['employee_id' => $employee->id, 'name' => $name],
            null,
            'حذف مستند «'.$name.'» ('.$type.') من ملف الموظف «'.$employee->name.'»'
        );

        return redirect()
            ->back()
            ->with('success', 'تم حذف المستند بنجاح');
    }
}
