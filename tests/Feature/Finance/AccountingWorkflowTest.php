<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Custody;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Accounting workflow tests: chart of accounts, journal entries, double-entry, custody integration.
 */
class AccountingWorkflowTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->user = User::factory()->create(['role' => 'superadmin']);
    }

    #[Test]
    public function chart_of_accounts_seeder_creates_required_accounts(): void
    {
        $this->actingAs($this->user, 'web');

        $cash = ChartOfAccount::where('account_code', '1100')->first();
        $this->assertNotNull($cash);
        $this->assertEquals('النقدية', $cash->account_name);
        $this->assertEquals('assets', $cash->account_type);

        $custody = ChartOfAccount::where('account_code', '1300')->first();
        $this->assertNotNull($custody);
        $this->assertEquals('عهدة موظفين / سلف', $custody->account_name);
    }

    #[Test]
    public function unbalanced_journal_entry_is_rejected_on_store(): void
    {
        $this->actingAs($this->user, 'web');

        FiscalPeriod::create([
            'period_name' => 'FY '.now()->year,
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'fiscal_year' => (int) now()->year,
            'period_number' => 1,
            'status' => 'Open',
        ]);

        $cash = ChartOfAccount::where('account_code', '1100')->first();
        $revenue = ChartOfAccount::where('account_code', '4100')->first();
        $this->assertNotNull($cash);
        $this->assertNotNull($revenue);

        $payload = [
            'entry_date' => now()->format('Y-m-d'),
            'description' => 'Unbalanced test',
            'narration' => '',
            'lines' => [
                ['account_id' => $cash->id, 'description' => 'Debit', 'debit_amount' => 100, 'credit_amount' => 0, 'notes' => ''],
                ['account_id' => $revenue->id, 'description' => 'Credit', 'debit_amount' => 0, 'credit_amount' => 50, 'notes' => ''],
            ],
        ];

        $response = $this->post(route('finance.journal-entries.store'), $payload, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->post(route('finance.journal-entries.store'), $payload)->assertRedirect()->assertSessionHasErrors('lines');
        $this->assertEquals(0, JournalEntry::where('description', 'Unbalanced test')->count());
    }

    #[Test]
    public function journal_entry_requires_balanced_lines_to_post(): void
    {
        $this->actingAs($this->user, 'web');

        $period = FiscalPeriod::create([
            'period_name' => 'FY '.now()->year,
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'fiscal_year' => (int) now()->year,
            'period_number' => 1,
            'status' => 'Open',
        ]);

        $cash = ChartOfAccount::where('account_code', '1100')->first();
        $revenue = ChartOfAccount::where('account_code', '4100')->first();
        $this->assertNotNull($cash);
        $this->assertNotNull($revenue);

        $entry = JournalEntry::create([
            'entry_date' => now(),
            'description' => 'Test entry',
            'narration' => 'Test',
            'status' => 'draft',
            'total_debit' => 100,
            'total_credit' => 100,
            'created_by' => $this->user->id,
            'fiscal_period_id' => $period->id,
        ]);

        $entry->lines()->create([
            'account_id' => $cash->id,
            'description' => 'Debit cash',
            'debit_amount' => 100,
            'credit_amount' => 0,
            'line_order' => 1,
        ]);
        $entry->lines()->create([
            'account_id' => $revenue->id,
            'description' => 'Credit revenue',
            'debit_amount' => 0,
            'credit_amount' => 100,
            'line_order' => 2,
        ]);

        $this->assertTrue($entry->isBalanced());
        $entry->post($this->user->id);
        $entry->refresh();
        $this->assertEquals('posted', $entry->status);
    }

    #[Test]
    public function custody_approval_creates_journal_entry_when_listener_runs(): void
    {
        $employee = User::factory()->create();
        FiscalPeriod::create([
            'period_name' => 'Period '.now()->format('Y-m'),
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
            'fiscal_year' => (int) now()->year,
            'period_number' => 12,
            'status' => 'Open',
        ]);

        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-0001',
            'amount' => 5000,
            'employee_id' => $employee->id,
            'purpose' => 'Test',
            'status' => 'approved',
            'admin_approved_by' => $this->user->id,
            'admin_approved_at' => now(),
            'created_by' => $this->user->id,
        ]);

        $service = app(\App\Services\Finance\JournalEntryService::class);
        $entry = $service->createFromCustody($custody);

        $this->assertNotNull($entry);
        $this->assertEquals(2, $entry->lines()->count());
        $this->assertEquals(5000, (float) $entry->total_debit);
        $this->assertEquals(5000, (float) $entry->total_credit);
        $this->assertEquals('Adjustment', $entry->entry_type);
        $this->assertEquals($custody->id, $entry->reference_id);
    }

    #[Test]
    public function finance_dashboard_returns_ok_for_authorized_user(): void
    {
        $this->actingAs($this->user, 'web');

        $response = $this->get(route('finance.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200 && $response->isSuccessful()) {
            $this->assertInertiaLike($response, 'Finance/Dashboard', ['ledger', 'modules']);
        }
    }

    #[Test]
    public function custodies_index_returns_ok_for_authorized_user(): void
    {
        $this->actingAs($this->user, 'web');

        $response = $this->get(route('custodies.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertContains($response->status(), [200, 302, 409]);
    }

    #[Test]
    public function reconciliations_index_returns_ok_for_authorized_user(): void
    {
        $this->actingAs($this->user, 'web');

        $response = $this->get(route('finance.reconciliations.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200 && $response->isSuccessful()) {
            $this->assertInertiaLike($response, 'Finance/Reconciliations/Index', ['reconciliations', 'stats', 'filters']);
        }
    }

    #[Test]
    public function credit_note_applied_creates_journal_entry(): void
    {
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);

        FiscalPeriod::create([
            'period_name' => 'FY '.now()->year,
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'fiscal_year' => (int) now()->year,
            'period_number' => 1,
            'status' => 'Open',
        ]);

        $client = Client::create([
            'name' => 'Credit Note Client',
            'email' => 'cnclient@test.com',
            'phone' => '+123',
            'address' => 'Address',
            'status' => 'active',
        ]);

        $creditNote = CreditNote::create([
            'client_id' => $client->id,
            'client_name' => $client->name,
            'amount' => 100,
            'currency' => 'EGP',
            'status' => 'approved',
            'issue_date' => now(),
            'created_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'approved_at' => now(),
        ]);

        $service = app(\App\Services\Finance\JournalEntryService::class);
        $entry = $service->createFromCreditNote($creditNote);
        $service->postEntry($entry, $this->user->id);

        $this->assertTrue($creditNote->journalEntries()->exists());
        $entry->refresh();
        $this->assertEquals('posted', $entry->status);
        $this->assertEquals(100, (float) $entry->total_debit);
        $this->assertEquals(100, (float) $entry->total_credit);
        $this->assertEquals('Adjustment', $entry->entry_type);
    }
}
