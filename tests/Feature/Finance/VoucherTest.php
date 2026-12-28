<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\Voucher;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class VoucherTest extends FinanceAuditTestCase
{
    private function pay(array $extra = []): Payment
    {
        $bank = \App\Models\Finance\BankAccount::firstOrCreate(['account_name' => 'بنك السند'], [
            'tenant_id' => $this->tenant, 'account_number' => '1', 'bank_name' => 'ب', 'currency' => 'EGP', 'status' => 'active',
            'account_id' => \App\Models\Finance\ChartOfAccount::where('account_code', '1100')->value('id'),
        ]);
        $this->post(route('finance.payments.store'), array_merge([
            'bank_account_id' => $bank->id,
            'client_name' => 'عميل السند', 'amount' => 1500, 'currency' => 'EGP', 'payment_method' => 'instapay',
            'payment_date' => now()->toDateString(), 'status' => 'completed',
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return Payment::query()->latest('id')->firstOrFail();
    }

    private function voucher(string $source, int $id): Voucher
    {
        return Voucher::where('source_type', $source)->where('source_id', $id)->firstOrFail();
    }

    public function test_money_records_issue_numbered_vouchers_that_are_never_reused(): void
    {
        $first = $this->pay();
        $expense = Expense::create([
            'tenant_id' => $this->tenant, 'category' => 'operating', 'description' => 'أسمنت', 'amount' => 300,
            'currency' => 'EGP', 'expense_date' => now(), 'status' => 'pending', 'payment_method' => 'instapay', 'created_by' => $this->admin->id,
        ]);
        $this->assertSame(0, Voucher::where('source_type', 'expense')->count(), 'لا سند قبل الاعتماد');
        $expense->update(['status' => 'approved']);

        $this->assertSame([1, 'receipt'], [(int) $this->voucher('payment', $first->id)->number, $this->voucher('payment', $first->id)->type]);
        $this->assertSame('PV-00001', $this->voucher('expense', $expense->id)->code);

        $first->save(); // الحفظ مرة أخرى لا يصدر سنداً ثانياً
        $first->delete();
        $this->assertSame(2, (int) $this->voucher('payment', $this->pay()->id)->number);
        $this->assertSame(1, Voucher::where('source_type', 'payment')->where('source_id', $first->id)->count());
    }

    public function test_list_search_book_number_and_two_copy_print(): void
    {
        $voucher = $this->voucher('payment', $this->pay()->id);
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد الحديد']);

        // لا دفعة بلا مستحق: استلام من المورد ينشئ الذمة
        $item = \App\Models\InventoryItem::create(['name' => 'حديد', 'unit' => 'طن', 'quantity' => 0, 'purchase_price' => 200,
            'warehouse_id' => \App\Models\Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W1', 'is_active' => true])->id]);
        $this->post(route('warehouses.movements.store'), ['item_id' => $item->id, 'type' => 'in', 'quantity' => 1, 'supplier_id' => $supplier->id, 'unit_price' => 200])
            ->assertSessionHasNoErrors();

        $this->post(route('finance.supplier-payments.store', $supplier), [
            'amount' => 200, 'payment_date' => now()->toDateString(), 'payment_method' => 'instapay',
        ])->assertSessionHasNoErrors()->assertRedirect(route('finance.supplier-payments.index'));
        $supplierPayment = SupplierPayment::firstOrFail();
        $this->assertSame(1, JournalEntry::where('reference_type', 'supplier_payment')->where('reference_id', $supplierPayment->id)->count());

        $this->get(route('finance.supplier-payments.index'))->assertInertia(fn (Assert $p) => $p->component('Finance/SupplierPayments/Index')->has('payments.data', 1));
        $this->get(route('finance.supplier-payments.create'))->assertInertia(fn (Assert $p) => $p->component('Finance/SupplierPayments/Create')->has('suppliers', 1));

        $this->put(route('finance.vouchers.update', $voucher->id), ['book_number' => 'B-77'])->assertSessionHasNoErrors();

        foreach (['B-77', 'RV-00001', 'عميل السند'] as $term) {
            $this->get(route('finance.vouchers.index', ['search' => $term, 'type' => 'receipt']))
                ->assertInertia(fn (Assert $p) => $p->component('Finance/Vouchers/Index')->has('vouchers.data', 1)->where('vouchers.data.0.book_number', 'B-77'));
        }
        $this->get(route('finance.vouchers.index', ['search' => 'الحديد']))
            ->assertInertia(fn (Assert $p) => $p->has('vouchers.data', 1)->where('vouchers.data.0.party', 'مورد الحديد'));

        $this->get(route('finance.vouchers.print', $voucher->id))->assertOk()
            ->assertSeeInOrder(['نسخة العميل', 'نسخة الشركة'])->assertSee('إنستاباي')->assertSee('B-77')->assertSee('1,500.00')->assertSee('ألف');
    }

    public function test_cost_center_chosen_or_taken_from_clients_project_reaches_the_journal(): void
    {
        $general = CostCenter::create(['code' => 'ADM', 'name' => 'الإدارة']);
        $centers = fn (Payment $p) => JournalEntry::where('reference_type', 'payment')->where('reference_id', $p->id)->firstOrFail()->lines->pluck('cost_center_id')->unique()->all();

        $this->assertSame([$general->id], $centers($this->pay(['cost_center_id' => $general->id])));

        $client = \App\Models\Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل بمشروع', 'email' => 'c@example.test']);
        $project = Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'برج', 'code' => 'PRJ-V-1', 'start_date' => now()]);
        $this->assertSame([CostCenter::idForProject($project->id)], $centers($this->pay(['client_id' => $client->id])));
    }

    public function test_vouchers_need_their_permission_and_hide_salaries(): void
    {
        $this->pay();
        $this->actingAs(User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]), 'web');

        $this->getJson(route('finance.vouchers.index'))->assertForbidden();
        $this->getJson(route('finance.supplier-payments.index'))->assertForbidden();
    }
}
