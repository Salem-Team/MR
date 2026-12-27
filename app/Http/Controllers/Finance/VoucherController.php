<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\Voucher;
use App\Services\Finance\VoucherService;
use App\Support\FinanceBranch;
use App\Support\Money\ArabicAmountWords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $type = array_key_exists((string) $request->query('type'), Voucher::TYPES) ? $request->query('type') : null;
        $search = trim((string) $request->query('search'));

        $query = $this->visible($request)->with('attachments')->when($type, fn ($q) => $q->where('type', $type))->latest('id');
        if ($search !== '') {
            VoucherService::search($query, $search);
        }

        return Inertia::render('Finance/Vouchers/Index', [
            'vouchers' => $query->paginate(15)->withQueryString()->through(fn (Voucher $v) => VoucherService::describe($v) + [
                'attachments' => $v->attachments->map->only(['id', 'original_filename', 'file_size'])->values(),
            ]),
            'filters' => ['type' => $type, 'search' => $search],
            'can' => ['edit' => $request->user()->can('finance.vouchers.edit')],
        ]);
    }

    public function update(Request $request, int $voucher)
    {
        $data = $request->validateForm(['book_number' => 'nullable|string|max:50']);
        $this->visible($request)->findOrFail($voucher)->update($data);

        return back()->with('success', 'تم حفظ رقم الدفتر');
    }

    public function print(Request $request, int $voucher)
    {
        $data = VoucherService::describe($this->visible($request)->findOrFail($voucher));

        return response()->view('exports.voucher-print', [
            'v' => $data,
            'words' => ArabicAmountWords::format($data['amount'], $data['currency']),
            'office_name' => (string) branding()->displayName(),
            'logo_data_uri' => \App\Support\Pdf\PdfExportHelper::logoDataUri(),
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    public function storeAttachment(Request $request, int $voucher)
    {
        $model = $this->visible($request)->findOrFail($voucher);
        $request->validateForm(['file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240']);
        $file = $request->file('file');

        $model->attachments()->create([
            'original_filename' => Str::limit($file->getClientOriginalName(), 200, ''),
            'file_path' => $file->store('voucher-attachments/'.$model->id, 'local'),
            'file_size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'تم رفع المرفق');
    }

    public function downloadAttachment(Request $request, int $voucher, int $attachment)
    {
        $file = $this->visible($request)->findOrFail($voucher)->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk('local')->exists($file->file_path), 404);

        return Storage::disk('local')->download($file->file_path, $file->original_filename);
    }

    public function destroyAttachment(Request $request, int $voucher, int $attachment)
    {
        $file = $this->visible($request)->findOrFail($voucher)->attachments()->findOrFail($attachment);
        Storage::disk('local')->delete($file->file_path);
        $file->delete();

        return back()->with('success', 'تم حذف المرفق');
    }

    private function visible(Request $request)
    {
        return FinanceBranch::limit(Voucher::query(), FinanceBranch::lockedTo($request->user()))->when(! $request->user()->can('hr.salaries.view_all'), fn ($q) => $q->whereNotIn('source_type', VoucherService::SALARY_SOURCES));
    }
}
