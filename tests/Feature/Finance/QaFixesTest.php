<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\PriceQuote;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\ReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class QaFixesTest extends FinanceAuditTestCase
{
    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'status' => 'active']);
    }

    public function test_supplier_advance_is_allowed_but_overpayment_is_not(): void
    {
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);
        $data = ['amount' => 200, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash'];

        $this->post(route('finance.supplier-payments.store', $supplier), $data)->assertSessionHasErrors('amount');
        $this->fundCash();
        $this->post(route('finance.supplier-payments.store', $supplier), $data + ['is_advance' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $supplier->payments()->count());
    }

    public function test_client_advance_is_a_credit_on_the_statement(): void
    {
        $client = $this->client();
        Payment::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'client_name' => 'عميل', 'amount' => 300, 'currency' => 'EGP',
            'payment_method' => 'cash', 'payment_date' => now(), 'status' => 'completed', 'is_advance' => true]);

        $this->assertEquals(-300, app(ReportService::class)->getClientStatement($client->id, now()->startOfYear(), now())['closing_balance']);
    }

    public function test_view_only_user_cannot_write_invoices(): void
    {
        $gov = GovernmentInvoice::create(['government_entity' => 'جهة', 'invoice_number' => 'G-1', 'items' => [], 'subtotal' => 0, 'tax_rate' => 0,
            'tax_amount' => 0, 'total' => 0, 'currency' => 'EGP', 'status' => 'draft', 'invoice_date' => now()]);
        $role = Role::create(['name' => 'مشاهد', 'slug' => 'view-only', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::where('slug', 'like', 'finance.%.view')->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        $this->post(route('finance.invoices.store'), [
            'client_name' => 'عميل', 'items' => [['description' => 'أ', 'quantity' => 1, 'rate' => 10, 'amount' => 10]],
            'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => now()->toDateString(),
        ])->assertRedirectContains('/unauthorized');
        $this->get(route('finance.invoices.create'))->assertRedirectContains('/unauthorized');
        $this->put(route('finance.government-invoices.update', $gov), [])->assertRedirectContains('/unauthorized');
        $this->assertSame(0, Invoice::count());
    }

    public function test_other_tenant_ids_are_rejected_and_legacy_null_rows_still_work(): void
    {
        $other = Tenant::create(['name' => 'أخرى', 'slug' => 'other-'.uniqid()])->id;
        $client = $this->client();
        $client->forceFill(['tenant_id' => $other])->saveQuietly();
        $bank = BankAccount::create(['account_name' => 'أجنبي', 'bank_name' => 'بنك', 'account_number' => uniqid(), 'currency' => 'EGP']);
        $bank->forceFill(['tenant_id' => $other])->saveQuietly();
        $invoice = Invoice::create(['tenant_id' => $other, 'client_name' => 'عميل', 'items' => [], 'subtotal' => 0, 'tax_amount' => 0, 'total' => 0, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => now()]);
        $data = ['client_id' => $client->id, 'invoice_id' => $invoice->id, 'bank_account_id' => $bank->id, 'client_name' => 'عميل', 'amount' => 10,
            'currency' => 'EGP', 'payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'status' => 'completed'];

        $this->post(route('finance.payments.store'), $data)->assertSessionHasErrors(['client_id', 'invoice_id', 'bank_account_id']);
        $this->assertNull(BankAccount::find($bank->id));

        $bank->forceFill(['tenant_id' => null])->saveQuietly();
        $this->post(route('finance.payments.store'), ['client_id' => null, 'invoice_id' => null] + $data)->assertSessionHasNoErrors();
    }

    public function test_receipts_are_stored_and_kept_when_editing_without_a_file(): void
    {
        Storage::fake('public');
        $data = ['category' => 'other', 'description' => 'إيصال', 'amount' => 50, 'currency' => 'EGP', 'expense_date' => now()->toDateString(), 'status' => 'draft'];

        $this->post(route('finance.expenses.store'), $data + ['receipt_file' => UploadedFile::fake()->create('r.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
        $expense = Expense::latest('id')->firstOrFail();
        $this->assertStringStartsWith('expense-receipts/', $expense->receipt_file);
        Storage::disk('public')->assertExists($expense->receipt_file);

        $this->post(route('finance.expenses.update', $expense), ['_method' => 'put', 'receipt_file' => ''] + $data)->assertSessionHasNoErrors();
        $this->assertSame($expense->receipt_file, $expense->fresh()->receipt_file);

        $petty = PettyCash::create(['expense_date' => now(), 'description' => 'نثرية', 'amount' => 10, 'currency' => 'EGP', 'employee_name' => 'موظف',
            'receipt_file' => 'petty-cash-receipts/old.pdf', 'created_by' => $this->admin->id]);
        $this->post(route('finance.petty-cash.update', $petty), ['_method' => 'put', 'receipt_file' => '', 'expense_date' => now()->toDateString(),
            'description' => 'نثرية', 'amount' => 10, 'currency' => 'EGP', 'employee_name' => 'موظف'])->assertSessionHasNoErrors();
        $this->assertSame('petty-cash-receipts/old.pdf', $petty->fresh()->receipt_file);
    }

    public function test_editing_a_normal_quote_with_blank_offer_fields_keeps_it_normal(): void
    {
        $client = $this->client();
        $quote = PriceQuote::create(['tenant_id' => $this->tenant, 'quote_number' => 'PQ-QA', 'client_id' => $client->id, 'client_name' => 'عميل',
            'items' => [], 'currency' => 'EGP', 'status' => 'draft', 'quote_date' => now()]);
        $data = ['client_id' => $client->id, 'currency' => 'EGP', 'columns' => null, 'items' => [['description' => 'أ', 'quantity' => 1, 'rate' => 10, 'amount' => 10]],
            'tax_enabled' => false, 'tax_mode' => 'none', 'document_tax_rate' => 0, 'status' => 'draft', 'quote_date' => now()->toDateString()];
        $blank = ['offer' => ['subtitle' => '', 'city' => '', 'sections' => []]];

        $this->put(route('finance.price-quotes.update', $quote), $data + $blank)->assertSessionHasNoErrors();
        $this->assertNull($quote->fresh()->offer);

        $quote->update(['offer' => ['subtitle' => 'قديم']]);
        $this->put(route('finance.price-quotes.update', $quote), $data + ['offer' => ['subtitle' => 'جديد']])->assertSessionHasNoErrors();
        $this->assertSame('جديد', $quote->fresh()->offer['subtitle']);
    }
}
