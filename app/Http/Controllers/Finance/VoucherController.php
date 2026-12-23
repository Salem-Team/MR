<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\Voucher;
use App\Services\Finance\VoucherService;
use App\Support\Money\ArabicAmountWords;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $type = array_key_exists((string) $request->query('type'), Voucher::TYPES) ? $request->query('type') : null;
        $search = trim((string) $request->query('search'));

        $query = $this->visible($request)->when($type, fn ($q) => $q->where('type', $type))->latest('id');
        if ($search !== '') {
            VoucherService::search($query, $search);
        }

        return Inertia::render('Finance/Vouchers/Index', [
            'vouchers' => $query->paginate(15)->withQueryString()->through(fn (Voucher $v) => VoucherService::describe($v)),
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

    private function visible(Request $request)
    {
        return Voucher::query()->when(! $request->user()->can('hr.salaries.view_all'), fn ($q) => $q->whereNotIn('source_type', VoucherService::SALARY_SOURCES));
    }
}
