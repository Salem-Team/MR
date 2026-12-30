<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntryLine;
use App\Models\ModuleSetting;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TaxInvoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaxInvoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        ModuleSetting::forgetCache();
        $tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $tenant]);
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $tenant]);
        $admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    private function saveSettings(array $override = [])
    {
        return $this->put('/system/settings/modules/tax_invoice', $override + [
            'seller_name' => 'شركة تجربة', 'vat_number' => '300000000000003', 'commercial_register' => '7000000000', 'phone' => '+966500000000',
            'address' => "شارع\nالرياض", 'prefix' => '', 'start_number' => 34, 'vat_rate' => 15, 'retention_percent' => 10, 'currency' => 'SAR',
        ]);
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'is_tax_invoice' => true, 'client_name' => 'عميل', 'client_tax_number' => '300000000000013', 'client_commercial_register' => '7000000001',
            'items' => [['description' => 'تنفيذ اعمال كهربائية', 'details' => 'المرحلة الأولى', 'quantity' => 1, 'rate' => 134947, 'amount' => 134947]],
            'tax_rate' => 15, 'retention_percent' => 10, 'currency' => 'SAR', 'exchange_rate' => 1, 'status' => 'sent', 'invoice_date' => now()->toDateString(),
        ];
    }

    private function balance(string $column, string $value): float
    {
        $lines = JournalEntryLine::whereIn('account_id', ChartOfAccount::where($column, $value)->pluck('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return round((float) ($lines->sum('debit_amount') - $lines->sum('credit_amount')), 2);
    }

    #[Test]
    public function it_needs_settings_then_matches_the_reference_invoice(): void
    {
        $this->post('/finance/invoices', $this->payload())->assertSessionHasErrors('is_tax_invoice');
        $this->saveSettings(['vat_number' => '123'])->assertSessionHasErrors('vat_number');
        $this->saveSettings()->assertSessionHasNoErrors();
        $this->post('/finance/invoices', $this->payload(['client_tax_number' => '12']))->assertSessionHasErrors('client_tax_number');
        $this->post('/finance/invoices', $this->payload())->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $this->assertSame('00034', $invoice->invoice_number);
        $this->assertSame(['134947.00', '20242.05', '13494.70', '141694.35'], [$invoice->subtotal, $invoice->tax_amount, $invoice->retention_amount, $invoice->total]);

        $this->assertSame(141694.35, $this->balance('account_code', '1200'));
        $this->assertSame(-134947.0, $this->balance('account_code', '4100'));
        $this->assertSame(-20242.05, $this->balance('system_key', 'vat_output'));
        $this->assertSame(13494.70, $this->balance('system_key', 'client_retention'));

        $tlv = base64_decode(TaxInvoice::qrPayload($invoice));
        $fields = [];
        for ($i = 0; $i < strlen($tlv); $i += 2 + $length) {
            $length = ord($tlv[$i + 1]);
            $fields[ord($tlv[$i])] = substr($tlv, $i + 2, $length);
        }
        $this->assertSame([1, 2, 3, 4, 5], array_keys($fields));
        $this->assertSame(['شركة تجربة', '300000000000003', '141694.35', '20242.05'], [$fields[1], $fields[2], $fields[4], $fields[5]]);
        $this->assertStringStartsWith(now()->toDateString().'T', $fields[3]);

        $this->get("/finance/invoices/{$invoice->id}/export?format=print")->assertOk()
            ->assertSee('TAX Invoice')->assertSee('300000000000013')->assertSee('155,189.05')->assertSee('-13,494.70')->assertSee('المرحلة الأولى');
    }

    #[Test]
    public function an_issued_invoice_is_frozen_and_its_number_never_reused(): void
    {
        $this->saveSettings();
        $this->post('/finance/invoices', $this->payload(['status' => 'draft']))->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $this->saveSettings(['seller_name' => 'اسم معدل']);
        // إصدار المسودة يأخذ آخر بيانات للمنشأة
        $this->put("/finance/invoices/{$invoice->id}", $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('اسم معدل', $invoice->fresh()->seller['name']);

        $this->saveSettings(['seller_name' => 'اسم ثالث']);
        $changed = $this->payload(['notes' => 'ملاحظة', 'retention_percent' => 0]);
        $this->put("/finance/invoices/{$invoice->id}", $changed)->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['ملاحظة', 'اسم معدل', '141694.35'], [$invoice->notes, $invoice->seller['name'], $invoice->total]);

        $this->put("/finance/invoices/{$invoice->id}", $this->payload(['status' => 'draft']))->assertSessionHasErrors('error');
        $this->delete("/finance/invoices/{$invoice->id}")->assertSessionHasErrors('error');

        $this->put("/finance/invoices/{$invoice->id}", $this->payload(['status' => 'cancelled']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('system_key', 'vat_output'));

        $this->post('/finance/invoices', $this->payload(['status' => 'draft']))->assertSessionHasNoErrors();
        $draft = Invoice::query()->latest('id')->first();
        $this->assertSame('00035', $draft->invoice_number);
        $draft->delete();
        $this->assertSame('00036', TaxInvoice::nextNumber());
        // الفاتورة العادية على تسلسلها
        $this->assertStringStartsWith('INV-', Invoice::generateInvoiceNumber());
    }

    #[Test]
    public function the_logo_is_kept_when_settings_are_saved_without_a_new_one(): void
    {
        Storage::fake('public');
        $this->saveSettings(['logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $path = ModuleSetting::get('tax_invoice.logo');
        Storage::disk('public')->assertExists($path);
        $this->saveSettings()->assertSessionHasNoErrors();
        $this->assertSame($path, ModuleSetting::get('tax_invoice.logo'));
        $this->saveSettings(['logo' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');
    }
}
