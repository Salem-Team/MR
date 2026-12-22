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

class SupplierPaymentController extends Controller
{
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

        return back()->with('success', 'تم تسجيل دفعة المورد');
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
