<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'contact_person' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'status' => 'required|in:active,inactive',
            'kind' => ['sometimes', Rule::in(array_keys(Supplier::KINDS))],
            'tax_number' => 'nullable|string|max:50',
            'commercial_register' => 'nullable|string|max:50',
        ];
    }

    public function store(Request $request)
    {
        Supplier::create($request->validateForm(self::rules()));

        return back()->with('success', 'تم إضافة المورد بنجاح');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($request->validateForm(self::rules()));

        return back()->with('success', 'تم تحديث المورد بنجاح');
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->supplyOrders()->exists()) {
            throw ValidationException::withMessages(['supplier' => 'لا يمكن حذف مورد لديه أوامر توريد']);
        }
        foreach (['supplier_invoices', 'supplier_payments', 'progress_claims', 'expenses', 'cheques', 'bank_instruments', 'journal_entry_lines'] as $table) {
            if (DB::table($table)->where('supplier_id', $supplier->id)->exists()) {
                throw ValidationException::withMessages(['supplier' => 'لا يمكن حذف مورد له فواتير أو دفعات أو مستخلصات أو قيود. غيّر حالته إلى غير نشط']);
            }
        }
        $supplier->delete();

        return back()->with('success', 'تم حذف المورد');
    }
}
