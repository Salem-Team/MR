<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * التحقق من أن «المستندات التجارية» و«التحصيل والبنوك» و«ملفات العملاء»
 * ترجع استجابة Inertia صحيحة (باك + مكوّن فرونت متوقع + خصائص أساسية).
 * يطابق عناصر السايدبار تحت المالية.
 */
class FinanceDocumentsCollectionBankSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    /** @return array<string, string> */
    protected function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function commercial_documents_invoices_index_and_create_inertia_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $index = $this->get(route('finance.invoices.index'), $this->inertiaHeaders());
        $this->assertContains($index->status(), [200, 409], 'Invoices index should return 200 or Inertia version conflict');
        if ($index->status() === 200) {
            $this->assertInertiaLike($index, 'Finance/Invoices/Index', ['invoices', 'stats', 'can']);
        }

        $create = $this->get(route('finance.invoices.create'), $this->inertiaHeaders());
        $this->assertContains($create->status(), [200, 409]);
        if ($create->status() === 200) {
            $this->assertInertiaLike($create, 'Finance/Invoices/Create', ['clients']);
        }
    }

    #[Test]
    public function client_files_index_and_create_inertia_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $index = $this->get(route('finance.client-files.index'), $this->inertiaHeaders());
        $this->assertContains($index->status(), [200, 409], 'Client files index');
        if ($index->status() === 200) {
            $this->assertInertiaLike($index, 'Finance/ClientFiles/Index', ['clientFiles', 'clients', 'can']);
        }

        $create = $this->get(route('finance.client-files.create'), $this->inertiaHeaders());
        $this->assertContains($create->status(), [200, 302, 409]);
        if ($create->status() === 302) {
            $loc = (string) $create->headers->get('Location');
            $this->assertTrue(
                // صفحات العملاء مساراتها تحت /leads
                str_contains($loc, '/leads/'),
                'finance.client-files.create should redirect to clients create/edit: '.$loc
            );
        }
        if ($create->status() === 200) {
            $this->assertInertiaLike($create, 'Finance/ClientFiles/Create', ['clients', 'hubOnly']);
        }
    }

    #[Test]
    public function payments_index_and_create_inertia_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $index = $this->get(route('finance.payments.index'), $this->inertiaHeaders());
        $this->assertContains($index->status(), [200, 409]);
        if ($index->status() === 200) {
            $this->assertInertiaLike($index, 'Finance/Payments/Index', ['payments', 'stats', 'clients', 'invoices', 'can']);
        }

        $create = $this->get(route('finance.payments.create'), $this->inertiaHeaders());
        $this->assertContains($create->status(), [200, 409]);
        if ($create->status() === 200) {
            $this->assertInertiaLike($create, 'Finance/Payments/Create', ['clients', 'invoices', 'bankAccounts']);
        }
    }

    #[Test]
    public function bank_accounts_index_and_create_inertia_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $index = $this->get(route('finance.bank-accounts.index'), $this->inertiaHeaders());
        $this->assertContains($index->status(), [200, 409]);
        if ($index->status() === 200) {
            $this->assertInertiaLike($index, 'Finance/BankAccounts/Index', ['bankAccounts', 'stats', 'can']);
        }

        $create = $this->get(route('finance.bank-accounts.create'), $this->inertiaHeaders());
        $this->assertContains($create->status(), [200, 409]);
        if ($create->status() === 200) {
            $this->assertInertiaLike($create, 'Finance/BankAccounts/Create', []);
        }
    }

    #[Test]
    public function bank_account_form_links_and_keeps_its_ledger_account(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $ledger = \App\Models\Finance\ChartOfAccount::create(['account_code' => '1111', 'account_name' => 'بنك', 'account_type' => 'assets', 'normal_balance' => 'debit', 'status' => 'active']);
        $data = ['account_name' => 'جاري', 'bank_name' => 'بنك', 'account_number' => 'T-1', 'currency' => 'EGP', 'opening_date' => '2026-01-01', 'account_id' => $ledger->id];

        $this->post(route('finance.bank-accounts.store'), $data)->assertSessionHasNoErrors();
        $bank = \App\Models\Finance\BankAccount::where('account_number', 'T-1')->firstOrFail();
        $this->assertSame($ledger->id, $bank->account_id);

        $this->get(route('finance.bank-accounts.edit', $bank))->assertInertia(fn ($page) => $page
            ->where('bankAccount.account_id', $ledger->id)
            ->where('accounts', fn ($accounts) => collect($accounts)->contains('id', $ledger->id)));
    }

    #[Test]
    public function reconciliations_index_and_create_inertia_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $index = $this->get(route('finance.reconciliations.index'), $this->inertiaHeaders());
        $this->assertContains($index->status(), [200, 409]);
        if ($index->status() === 200) {
            $this->assertInertiaLike($index, 'Finance/Reconciliations/Index', ['reconciliations', 'stats', 'filters']);
        }

        $create = $this->get(route('finance.reconciliations.create'), $this->inertiaHeaders());
        $this->assertContains($create->status(), [200, 409]);
        if ($create->status() === 200) {
            $this->assertInertiaLike($create, 'Finance/Reconciliations/Create', ['type', 'entities']);
        }
    }
}
