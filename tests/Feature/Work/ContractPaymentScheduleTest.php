<?php

namespace Tests\Feature\Work;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractPaymentSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContractPaymentScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function headers(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function userWith(array $slugs, ?int $tenantId = null): User
    {
        $tenantId = $tenantId ?? (int) Tenant::query()->value('id');
        $role = Role::create([
            'name' => 'r'.uniqid(),
            'slug' => 'r'.uniqid(),
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create([
            'role' => 'manager',
            'status' => 'active',
            'tenant_id' => $tenantId,
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function contract(array $attrs = []): Contract
    {
        $client = Client::create([
            'tenant_id' => auth()->user()?->tenant_id,
            'name' => 'عميل جدول '.uniqid(),
            'email' => uniqid().'@example.com',
            'status' => 'active',
        ]);

        return Contract::create(array_merge([
            'tenant_id' => $client->tenant_id,
            'contract_number' => 'CNT-PS-'.uniqid(),
            'subject' => 'عقد جدول دفعات',
            'client_id' => $client->id,
            'party_type' => 'client',
            'party_id' => $client->id,
            'type' => 'service',
            'value' => 1000,
            'currency' => 'EGP',
            'status' => 'draft',
            'created_by' => auth()->id(),
        ], $attrs));
    }

    #[Test]
    public function replace_saves_rows_when_totals_match(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);

        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['title' => 'دفعة أولى', 'percentage' => 40, 'due_date' => '2026-01-15', 'status' => 'pending'],
                ['title' => 'دفعة ثانية', 'percentage' => 60, 'milestone' => 'التسليم', 'status' => 'pending'],
            ],
        ], $this->headers())->assertRedirect(route('work.contracts.show', $contract));

        $rows = $contract->paymentSchedules()->orderBy('sort_order')->get();
        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(1000.0, (float) $rows->sum('amount'), 0.01);
        $this->assertSame(400.0, (float) $rows[0]->amount);
        $this->assertSame(600.0, (float) $rows[1]->amount);

        $show = $this->get(route('work.contracts.show', $contract), $this->headers());
        if ($show->status() === 200) {
            $this->assertSame('2026-01-15', $show->json('props.contract.payment_schedules.0.due_date'));
        }
    }

    #[Test]
    public function replace_rejects_mismatched_total(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);

        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['title' => 'أ', 'amount' => 100, 'due_date' => '2026-01-01', 'status' => 'pending'],
                ['title' => 'ب', 'amount' => 200, 'due_date' => '2026-02-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertStatus(422);

        $this->assertSame(0, $contract->paymentSchedules()->count());
    }

    #[Test]
    public function paid_rows_cannot_be_changed_or_deleted(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);
        $paid = ContractPaymentSchedule::create([
            'tenant_id' => $contract->tenant_id,
            'contract_id' => $contract->id,
            'title' => 'مدفوعة',
            'percentage' => 50,
            'amount' => 500,
            'due_date' => '2026-01-01',
            'status' => 'paid',
            'sort_order' => 0,
        ]);
        ContractPaymentSchedule::create([
            'tenant_id' => $contract->tenant_id,
            'contract_id' => $contract->id,
            'title' => 'متبقية',
            'percentage' => 50,
            'amount' => 500,
            'due_date' => '2026-02-01',
            'status' => 'pending',
            'sort_order' => 1,
        ]);

        // محاولة حذف المدفوعة
        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['title' => 'متبقية فقط', 'amount' => 1000, 'due_date' => '2026-02-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertStatus(422);

        // محاولة تغيير مبلغ المدفوعة
        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['id' => $paid->id, 'title' => 'مدفوعة', 'amount' => 400, 'due_date' => '2026-01-01', 'status' => 'paid'],
                ['title' => 'متبقية', 'amount' => 600, 'due_date' => '2026-02-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertStatus(422);

        $this->assertSame(2, $contract->paymentSchedules()->count());
        $this->assertSame(500.0, (float) $paid->fresh()->amount);
    }

    #[Test]
    public function replace_requires_edit_permission(): void
    {
        $this->userWith(['work.contracts.view']);
        $contract = $this->contract();

        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['title' => 'أ', 'amount' => 1000, 'due_date' => '2026-01-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertStatus(403);
    }

    #[Test]
    public function schedule_is_tenant_isolated(): void
    {
        $tenantA = Tenant::query()->orderBy('id')->firstOrFail();
        $tenantB = Tenant::query()->where('id', '!=', $tenantA->id)->first()
            ?? Tenant::create(['name' => 'TB '.uniqid(), 'slug' => 'tb-'.uniqid(), 'status' => 'active']);

        $this->userWith(['work.contracts.view', 'work.contracts.edit'], (int) $tenantA->id);

        $foreign = Contract::withoutTenantScope()->create([
            'tenant_id' => $tenantB->id,
            'contract_number' => 'CNT-FOREIGN-'.uniqid(),
            'subject' => 'عقد أجنبي',
            'type' => 'service',
            'value' => 500,
            'currency' => 'EGP',
            'status' => 'draft',
            'party_type' => 'template',
        ]);

        $this->put(route('work.contracts.payment-schedule.replace', $foreign), [
            'rows' => [
                ['title' => 'أ', 'amount' => 500, 'due_date' => '2026-01-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertStatus(404);

        $this->assertSame(0, ContractPaymentSchedule::withoutTenantScope()->where('contract_id', $foreign->id)->count());
    }

    #[Test]
    public function show_flags_mismatch_after_value_change(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);
        ContractPaymentSchedule::create([
            'tenant_id' => $contract->tenant_id,
            'contract_id' => $contract->id,
            'title' => 'كاملة',
            'amount' => 1000,
            'due_date' => '2026-01-01',
            'status' => 'pending',
            'sort_order' => 0,
        ]);

        $contract->update(['value' => 1200]);

        $response = $this->get(route('work.contracts.show', $contract), $this->headers());
        $this->assertContains($response->status(), [200, 409]);
        if ($response->status() === 200 && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            $props = $response->json('props.contract');
            $this->assertFalse($props['payment_schedule_matches_value']);
            $this->assertEquals(1000.0, $props['payment_schedule_total']);
        }
    }

    #[Test]
    public function percentage_rounding_puts_remainder_on_last_row(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 100]);

        $this->put(route('work.contracts.payment-schedule.replace', $contract), [
            'rows' => [
                ['title' => '1', 'percentage' => 33.33, 'due_date' => '2026-01-01', 'status' => 'pending'],
                ['title' => '2', 'percentage' => 33.33, 'due_date' => '2026-02-01', 'status' => 'pending'],
                ['title' => '3', 'percentage' => 33.34, 'due_date' => '2026-03-01', 'status' => 'pending'],
            ],
        ], $this->headers())->assertRedirect();

        $sum = round((float) $contract->paymentSchedules()->sum('amount'), 2);
        $this->assertSame(100.0, $sum);
    }

    #[Test]
    public function rounding_only_absorbs_cents_never_real_differences(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);
        $url = route('work.contracts.payment-schedule.replace', $contract);
        $rows = fn (array $pcts) => ['rows' => array_map(fn ($p) => ['title' => 'د', 'percentage' => $p, 'due_date' => '2026-01-01', 'status' => 'pending'], $pcts)];

        $this->put($url, $rows([10]), $this->headers())->assertStatus(422);
        $this->put($url, $rows([100, 100, 50]), $this->headers())->assertStatus(422);
        $this->assertSame(0, $contract->paymentSchedules()->count());

        $this->put($url, $rows([33.33, 33.33, 33.33]), $this->headers())->assertRedirect();
        $this->assertEqualsWithDelta(1000.0, (float) $contract->paymentSchedules()->sum('amount'), 0.001);
    }

    #[Test]
    public function replace_rejects_duplicate_row_ids(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['value' => 1000]);
        $row = ContractPaymentSchedule::create([
            'tenant_id' => $contract->tenant_id,
            'contract_id' => $contract->id,
            'title' => 'أ',
            'amount' => 1000,
            'due_date' => '2026-01-01',
            'status' => 'pending',
            'sort_order' => 0,
        ]);
        $dup = ['id' => $row->id, 'title' => 'أ', 'amount' => 500, 'due_date' => '2026-01-01', 'status' => 'pending'];

        $this->put(route('work.contracts.payment-schedule.replace', $contract), ['rows' => [$dup, $dup]], $this->headers())
            ->assertStatus(422);
        $this->assertSame(1000.0, (float) $row->fresh()->amount);
    }
}
