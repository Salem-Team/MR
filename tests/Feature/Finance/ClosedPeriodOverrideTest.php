<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClosedPeriodOverrideTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
        $this->tenant = (int) Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        $this->period(now()->startOfMonth(), 'Open', 1);
        $this->period(now()->startOfMonth()->subMonth(), 'Closed', 2);
    }

    private function period($start, string $status, int $number): void
    {
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => "P{$number}", 'start_date' => $start->copy(), 'end_date' => $start->copy()->endOfMonth(),
            'status' => $status, 'fiscal_year' => now()->year, 'period_number' => $number, 'closed_at' => $status === 'Closed' ? now()->subMinute() : null,
        ]);
    }

    private function actingWith(string ...$permissions): void
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $permissions)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user);
    }

    private function payload(string $date): array
    {
        [$a, $b] = ChartOfAccount::orderBy('account_code')->take(2)->pluck('id')->all();

        return ['entry_date' => $date, 'description' => 'قيد', 'lines' => [['account_id' => $a, 'debit_amount' => 10], ['account_id' => $b, 'credit_amount' => 10]]];
    }

    private const BASE = ['finance.dashboard.view', 'finance.journal_entries.view', 'finance.journal_entries.create', 'finance.journal_entries.edit'];

    #[Test]
    public function a_draft_cannot_be_moved_into_a_closed_period_without_the_permission(): void
    {
        $this->actingWith(...self::BASE);
        $closed = now()->startOfMonth()->subDays(3)->toDateString();
        $this->post('/finance/journal-entries', $this->payload(now()->toDateString()))->assertSessionHasNoErrors();
        $entry = JournalEntry::sole();

        $this->put("/finance/journal-entries/{$entry->id}", $this->payload($closed))->assertSessionHasErrors();
        $this->assertSame(now()->toDateString(), $entry->fresh()->entry_date->toDateString());

        // حتى لو وصل التاريخ للمسودة بطريق آخر، الترحيل يحكم بالتاريخ
        $entry->fresh()->update(['entry_date' => $closed]);
        $this->post("/finance/journal-entries/{$entry->id}/post")->assertSessionHasErrors();
        $this->assertSame('draft', $entry->fresh()->status);
    }

    #[Test]
    public function the_permission_allows_posting_in_a_closed_period_and_is_logged(): void
    {
        $this->actingWith('finance.fiscal_periods.post_closed', ...self::BASE);
        $closed = now()->startOfMonth()->subDays(3)->toDateString();

        $this->post('/finance/journal-entries', $this->payload($closed))->assertSessionHasNoErrors();
        $entry = JournalEntry::sole();
        $this->post("/finance/journal-entries/{$entry->id}/post")->assertSessionHasNoErrors();

        $this->assertSame('posted', $entry->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['model_id' => $entry->id, 'action' => 'posted_in_closed_period']);
    }

    #[Test]
    public function reopening_needs_the_same_permission(): void
    {
        $period = FiscalPeriod::where('status', 'Closed')->sole();
        $url = "/finance/fiscal-periods/{$period->id}/reopen";
        $base = ['finance.dashboard.view', 'finance.fiscal_periods.view', 'finance.fiscal_periods.edit'];

        $this->actingWith(...$base);
        $this->get("/finance/fiscal-periods/{$period->id}")->assertInertia(fn ($page) => $page->where('can.reopen', false));
        $this->postJson($url)->assertForbidden();
        $this->assertSame('Closed', $period->fresh()->status);

        $this->actingWith('finance.fiscal_periods.post_closed', ...$base);
        $this->get("/finance/fiscal-periods/{$period->id}")->assertInertia(fn ($page) => $page->where('can.reopen', true));
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('Open', $period->fresh()->status);
    }
}
