<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Finance\BankAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SupplierPaymentController extends Controller
{
    public function index(Request $request)
    {
        $supplierId = $request->integer('supplier_id') ?: null;

        return Inertia::render('Finance/SupplierPayments/Index', [
            'payments' => SupplierPayment::with(['supplier:id,name', 'bankAccount:id,account_name'])
                ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
                ->latest('payment_date')->latest('id')->paginate(15)->withQueryString(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'filters' => ['supplier_id' => $supplierId],
            'can' => [
                'create' => $request->user()->can('finance.supplier_payments.create'),
                'delete' => $request->user()->can('finance.supplier_payments.delete'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Finance/SupplierPayments/Create', [
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'bankAccounts' => BankAccount::where('status', 'active')->orderBy('account_name')->get(['id', 'account_name', 'bank_name']),
            'methods' => array_keys(SupplierPayment::METHODS),
            'supplierId' => $request->integer('supplier_id') ?: null,
        ]);
    }

    public function store(Request $request, Supplier $supplier)
    {
        $data = $request->validateForm([
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'required|date',
            'payment_method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'bank_account_id' => ['nullable', 'integer', Rule::exists((new BankAccount)->getTable(), 'id')],
            'notes' => 'nullable|string|max:1000',
        ]);
        if ($data['payment_method'] === 'cash') {
            $data['bank_account_id'] = null;
        }

        try {
            DB::transaction(fn () => $supplier->payments()->create($data + ['created_by' => $request->user()->id, 'tenant_id' => $supplier->tenant_id]));
        } catch (\Exception $e) { // حساب ناقص في دليل الحسابات: الدفعة لا تُسجَّل بلا قيد
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $response = $request->routeIs('finance.*') ? redirect()->route('finance.supplier-payments.index') : back();

        return $response->with('success', 'تم تسجيل دفعة المورد');
    }

    public function destroy(Supplier $supplier, SupplierPayment $payment)
    {
        abort_unless($payment->supplier_id === $supplier->id, 404);
        try {
            DB::transaction(fn () => $payment->delete());
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }

        return back()->with('success', 'تم حذف الدفعة وعكس قيدها');
    }
}
