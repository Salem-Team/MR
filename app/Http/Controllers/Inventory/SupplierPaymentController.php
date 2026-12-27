<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Finance\BankAccount;
use App\Models\Finance\CostCenter;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Finance\InventoryPostingService;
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
            'payments' => SupplierPayment::with(['supplier:id,name', 'bankAccount:id,account_name', 'project:id,name', 'costCenter:id,code,name'])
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
            'bankAccounts' => BankAccount::where('status', 'active')->orderBy('account_name')->get(['id', 'account_name', 'bank_name', 'kind']),
            'methods' => array_keys(SupplierPayment::METHODS),
            'supplierId' => $request->integer('supplier_id') ?: null,
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'project_id']),
        ]);
    }

    public function store(Request $request, Supplier $supplier)
    {
        $data = $request->validateForm([
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'required|date',
            'payment_method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'bank_account_id' => ['nullable', 'integer', BankAccount::existsInFinanceContextRule()],
            'notes' => 'nullable|string|max:1000',
            'is_advance' => 'boolean',
            'project_id' => ['nullable', 'integer', Rule::in(Project::pluck('id'))],
            'cost_center_id' => ['nullable', 'integer', Rule::in(CostCenter::where('is_active', true)->pluck('id'))],
        ]);
        // المشروع بلا مركز محدد: مركز تكلفة المشروع نفسه
        if (! empty($data['project_id']) && empty($data['cost_center_id'])) {
            $data['cost_center_id'] = CostCenter::where('project_id', $data['project_id'])->value('id');
        }
        // النقدي من خزينة، وغيره من بنك
        $kind = $data['payment_method'] === 'cash' ? 'cash' : 'bank';
        if (! empty($data['bank_account_id']) && BankAccount::whereKey($data['bank_account_id'])->value('kind') !== $kind) {
            $data['bank_account_id'] = null;
        }

        try {
            DB::transaction(function () use ($data, $request, $supplier) {
                Supplier::whereKey($supplier->id)->lockForUpdate()->first(); // دفعتان متزامنتان لا تتجاوزان المستحق
                $due = round(app(InventoryPostingService::class)->supplierBalances(\Illuminate\Support\Carbon::create(9999, 12, 31))[$supplier->id] ?? 0, 2);
                // الدفعة المقدمة تسبق المستحق بطبيعتها
                if (! ($data['is_advance'] ?? false) && (float) $data['amount'] > $due + 0.001) {
                    throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المستحق للمورد ('.number_format(max(0, $due), 2).')']);
                }
                $supplier->payments()->create($data + ['created_by' => $request->user()->id, 'tenant_id' => $supplier->tenant_id]);
            });
        } catch (ValidationException $e) {
            throw $e;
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
