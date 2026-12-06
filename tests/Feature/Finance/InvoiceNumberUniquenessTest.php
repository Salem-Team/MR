<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase 13 — Data integrity: invoice numbers are unique.
 */
class InvoiceNumberUniquenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_invoice_numbers_are_unique(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $client = Client::create([
            'name' => 'Test Client',
            'email' => 'client-inv-unique@test.com',
            'phone' => '+966500000000',
            'status' => 'active',
        ]);
        $base = [
            'client_id' => $client->id,
            'client_name' => $client->name,
            'client_email' => $client->email,
            'total' => 100,
            'subtotal' => 100,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => 'draft',
            'invoice_date' => now()->toDateString(),
            'currency' => 'EGP',
        ];

        $inv1 = Invoice::create($base);
        $inv2 = Invoice::create($base);

        $this->assertNotSame($inv1->invoice_number, $inv2->invoice_number);
        $this->assertNotEmpty($inv1->invoice_number);
        $this->assertNotEmpty($inv2->invoice_number);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{4}$/', $inv1->invoice_number);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{4}$/', $inv2->invoice_number);
    }
}
