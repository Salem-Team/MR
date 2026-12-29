<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Contract;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\Warehouse;
use App\Services\Finance\JournalEntryService;
use App\Services\Inventory\MaterialReturnService;

/** طريقة الدفع والبنك يصلان للقيد في كل تحصيل، ومركز التكلفة المختار يصل لقيد الصرف. */
class PaymentMethodAndCenterFlowTest extends FinanceAuditTestCase
{
    private ChartOfAccount $bankChart;

    private function bank(string $code = '1110'): BankAccount
    {
        $chart = ChartOfAccount::where('account_code', '1100')->firstOrFail()->replicate();
        $chart->fill(['account_code' => $code, 'account_name' => 'بنك '.$code, 'opening_balance' => 100000])->save();

        return BankAccount::create(['account_name' => 'البنك '.$code, 'bank_name' => 'ب', 'account_number' => $code, 'currency' => 'EGP', 'status' => 'active', 'account_id' => $chart->id]);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'phone' => '0100', 'status' => 'prospect']);
    }

    /** @return array<int, int|null> */
    private function centers(string $type, int $id): array
    {
        return JournalEntryLine::whereHas('journalEntry', fn ($q) => $q->where('reference_type', $type)->where('reference_id', $id))->orderBy('line_order')->pluck('cost_center_id')->all();
    }

    public function test_visit_fee_paid_by_transfer_lands_on_the_bank(): void
    {
        $bank = $this->bank();
        $client = $this->client();
        $row = ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'stage' => 'visit', 'user_id' => $this->admin->id, 'assigned_at' => now(), 'meta' => ['fee_amount' => 500]]);
        $url = route('finance.visit-fees.confirm', $row->id);

        $this->postJson($url, ['amount' => 500, 'payment_method' => 'bank_transfer'])->assertJsonValidationErrors('bank_account_id');
        $this->assertSame(0, Payment::count());
        $this->post($url, ['amount' => 500, 'payment_method' => 'bank_transfer', 'bank_account_id' => $bank->id])->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame(['bank_transfer', $bank->id], [$payment->payment_method, $payment->bank_account_id]);
        $this->assertTrue(JournalEntryLine::where('account_id', $bank->account_id)->where('debit_amount', 500)->exists());
    }

    public function test_contract_instalment_carries_its_payment_method(): void
    {
        $bank = $this->bank();
        $contract = Contract::create(['tenant_id' => $this->tenant, 'client_id' => $this->client()->id, 'contract_number' => 'C-1', 'subject' => 'عقد', 'party_type' => 'client', 'type' => 'service', 'value' => 1000, 'currency' => 'EGP', 'status' => 'active', 'created_by' => $this->admin->id]);
        $row = ['title' => 'مقدم', 'due_date' => now()->toDateString(), 'amount' => 1000, 'status' => 'paid', 'payment_method' => 'bank_transfer'];
        $url = route('work.contracts.payment-schedule.replace', $contract);

        $this->putJson($url, ['rows' => [$row]])->assertJsonValidationErrors('rows.0.bank_account_id');
        $this->put($url, ['rows' => [$row + ['bank_account_id' => $bank->id]]])->assertSessionHasNoErrors();

        $this->assertSame(['bank_transfer', $bank->id], [Payment::sole()->payment_method, Payment::sole()->bank_account_id]);
    }

    public function test_transfer_expense_without_bank_uses_the_only_bank_and_never_guesses(): void
    {
        $bank = $this->bank();
        $expense = fn (string $no) => Expense::create(['tenant_id' => $this->tenant, 'amount' => 70, 'expense_number' => $no, 'description' => 'مصروف', 'category' => 'other', 'expense_date' => now(), 'status' => 'pending', 'payment_method' => 'bank_transfer', 'created_by' => $this->admin->id, 'requested_by' => $this->admin->id]);
        $service = app(JournalEntryService::class);

        $entry = $service->createFromExpense($expense('E-1'));
        $this->assertSame($bank->account_id, (int) $entry->lines->firstWhere('credit_amount', '>', 0)->account_id);

        $this->bank('1120');
        $this->expectException(\Throwable::class);
        $service->createFromExpense($expense('E-2'));
    }

    public function test_issue_charges_the_chosen_center_and_its_return_credits_the_same_one(): void
    {
        $client = $this->client();
        $center = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'CC-MNT', 'name' => 'الصيانة', 'is_active' => true]);
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'مخزن', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => 20, 'purchase_price' => 10, 'warehouse_id' => $warehouse->id]);
        $issue = function (array $extra) use ($item, $client): int {
            $this->post(route('warehouses.movements.store'), ['item_id' => $item->id, 'type' => 'out', 'quantity' => 2, 'client_id' => $client->id] + $extra)->assertSessionHasNoErrors();

            return (int) \App\Models\StockMovement::latest('id')->value('id');
        };

        $this->assertSame([$center->id, null], $this->centers('stock_issue', $issue(['cost_center_id' => $center->id])));
        // Excel يرسل الاسم أو الكود
        $this->assertSame([$center->id, null], $this->centers('stock_issue', $issue(['cost_center' => ' CC-MNT '])));

        $return = app(MaterialReturnService::class)->record($client->id, 'خشب', 'لوح', 'returned', 1, $warehouse->id, null);
        $this->assertSame([$center->id, null], $this->centers('stock_issue_return', $return->id));

        // المشروع يغلب المركز المختار
        $project = Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => 'P1', 'start_date' => now()]);
        $this->assertSame([CostCenter::idForProject($project->id), null], $this->centers('stock_issue', $issue(['cost_center_id' => $center->id, 'project_id' => $project->id])));
        $this->assertSame(0, JournalEntry::where('status', '!=', 'posted')->count());
    }
}
