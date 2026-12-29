<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Contract;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** كروت وجداول لوحة التحكم: أرقام صحيحة، ولا يظهر منها إلا ما تسمح به الصلاحية. */
class DashboardBoardsTest extends TestCase
{
    private User $admin;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['performance.dashboard_cache_ttl' => 0]);
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->admin = User::where('email', 'superadmin@admin.com')->first();
        $this->actingAs($this->admin);
        FiscalPeriod::create(['tenant_id' => $this->admin->tenant_id, 'period_name' => 'الحالي', 'start_date' => today()->subYear()->toDateString(), 'end_date' => today()->addYear()->toDateString(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open']);
        $this->client = Client::create(['name' => 'عميل', 'phone' => '01000000001', 'status' => 'active']);
    }

    private function props(User $user, string $query = ''): array
    {
        $this->actingAs($user);

        return $this->get('/dashboard'.$query)->assertOk()->viewData('page')['props'];
    }

    private function invoice(array $data = []): Invoice
    {
        return Invoice::create($data + [
            'client_id' => $this->client->id, 'client_name' => 'عميل', 'items' => [['description' => 'بند', 'quantity' => 1, 'unit_price' => 1000]],
            'subtotal' => 1000, 'tax_rate' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'sent',
            'invoice_date' => today()->toDateString(), 'due_date' => today()->subDays(3)->toDateString(), 'created_by' => $this->admin->id,
        ]);
    }

    #[Test]
    public function boards_carry_the_right_figures(): void
    {
        $project = Project::create(['code' => 'PRJ-T1', 'name' => 'فيلا', 'client_id' => $this->client->id, 'status' => 'in_progress', 'start_date' => today()->subMonth(), 'end_date' => today()->subDay(), 'created_by' => $this->admin->id]);
        Task::create(['name' => 'متأخرة', 'project_id' => $project->id, 'status' => 'todo', 'priority' => 'high', 'due_date' => today()->subDays(2), 'created_by' => $this->admin->id]);
        Task::create(['name' => 'ملغاة', 'project_id' => $project->id, 'status' => 'cancelled', 'priority' => 'low', 'due_date' => today()->subDays(2), 'created_by' => $this->admin->id]);
        $invoice = $this->invoice();
        $this->invoice(['status' => 'draft']);
        Payment::create(['invoice_id' => $invoice->id, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_number' => $invoice->invoice_number,
            'amount' => 400, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash', 'status' => 'completed', 'created_by' => $this->admin->id]);

        $b = $this->props($this->admin)['boards'];

        $this->assertSame(1, $b['clients']['total']);
        $this->assertSame([1, 1], [$b['projects']['active'], $b['projects']['late']]);
        $this->assertTrue($b['projects']['rows'][0]['late']);
        $this->assertSame(1, $b['tasks']['overdue']);
        $this->assertSame(['متأخرة'], array_column($b['tasks']['rows'], 'name'));
        $this->assertEquals([600, 1, 1], [$b['finance']['due_total'], $b['finance']['due_count'], $b['finance']['late_count']]);
        $this->assertEquals([1000, 400], [$b['finance']['trend'][5]['invoiced'], $b['finance']['trend'][5]['collected']]);
        $this->assertCount(1, $b['finance']['payments']);
        $this->assertIsArray($b['stock']);
    }

    #[Test]
    public function money_blind_user_gets_no_finance_or_contract_figures(): void
    {
        $this->invoice();
        Contract::create(['contract_number' => 'C-1', 'subject' => 'عقد', 'title' => 'عقد', 'client_id' => $this->client->id, 'type' => 'service', 'value' => 5000, 'status' => 'active', 'start_date' => today(), 'created_by' => $this->admin->id]);
        $user = User::factory()->create(['status' => 'active', 'role' => 'staff', 'tenant_id' => $this->admin->tenant_id]);
        $role = \App\Models\Role::create(['name' => 'blind', 'slug' => 'blind_test', 'display_name' => 'blind', 'tenant_id' => $this->admin->tenant_id]);
        $role->permissions()->sync(Permission::whereIn('slug', ['dashboard.view', 'finance.invoices.view', 'work.contracts.view', 'finance.figures.hidden'])->pluck('id'));
        $user->roles()->sync([$role->id]);

        $p = $this->props($user->fresh());

        $this->assertFalse($p['canViewFinance']);
        $this->assertFalse($p['canViewContracts']);
        $this->assertNull($p['boards']['finance']);
        $this->assertNull($p['boards']['stock']);
        $this->assertEquals(0, $p['contractsStats']['total_revenue']);

        $past = $this->props($user->fresh(), '?date='.today()->subDay()->toDateString());
        $this->assertNull($past['boards']['finance']);
        $this->assertNull($past['contractsStats']);
        $this->assertSame([], $past['activityTimeline']);
    }

    #[Test]
    public function past_date_shows_the_figures_as_they_were(): void
    {
        $day = today()->subDays(10);
        $stages = \App\Models\LeadStatus::ordered()->values();
        // عميل قديم تغيّرت مرحلته بعد اليوم المطلوب، وعميل setUp أُنشئ اليوم فلا يُحسب
        $this->travelTo($day->copy()->subDays(5));
        $old = Client::create(['name' => 'قديم', 'phone' => '01000000002', 'status' => 'active', 'lead_status_id' => $stages[0]->id]);
        $project = Project::create(['code' => 'PRJ-T2', 'name' => 'فيلا', 'client_id' => $old->id, 'status' => 'planning', 'start_date' => today(), 'created_by' => $this->admin->id]);
        $task = Task::create(['name' => 'كانت متأخرة', 'project_id' => $project->id, 'status' => 'todo', 'priority' => 'high', 'due_date' => $day->copy()->subDays(2), 'created_by' => $this->admin->id]);
        $running = Project::create(['code' => 'PRJ-T3', 'name' => 'كان شغالاً', 'client_id' => $old->id, 'status' => 'in_progress', 'start_date' => today(), 'end_date' => $day->copy()->subDay(), 'created_by' => $this->admin->id]);
        $item = \App\Models\InventoryItem::create(['name' => 'أسمنت', 'code' => 'IT-1', 'unit' => 'شيكارة', 'quantity' => 3, 'warehouse_id' => \App\Models\Warehouse::create(['name' => 'رئيسي', 'code' => 'W1'])->id]);
        \App\Models\ModuleSetting::set('inventory.low_stock_threshold', 5);
        $old->update(['follow_up_at' => $day->copy()->subDays(2)->setTime(10, 0)]);
        ClientActivity::log($old->id, null, 'follow_up_changed', 'تم تحديد موعد متابعة: '.$day->copy()->subDays(2)->format('Y-m-d').' 10:00');
        $this->travelBack();
        $old->update(['follow_up_at' => today()->addDays(5)]);
        ClientActivity::log($old->id, null, 'follow_up_changed', 'تم تحديد موعد متابعة: '.today()->addDays(5)->format('Y-m-d H:i'));
        $running->update(['status' => 'completed']);
        app(\App\Services\Inventory\WarehouseService::class)->addStock($item, 50);
        $old->update(['lead_status_id' => $stages[1]->id]);
        $task->update(['status' => 'completed', 'completed_at' => today()]);

        // مدفوعة بالكامل الآن، وكان عليها 600 في ذلك اليوم
        $invoice = $this->invoice(['invoice_date' => $day->copy()->subDays(5)->toDateString(), 'due_date' => $day->copy()->subDay()->toDateString()]);
        foreach ([[400, $day], [600, today()]] as [$amount, $on]) {
            Payment::create(['invoice_id' => $invoice->id, 'client_id' => $old->id, 'client_name' => 'قديم', 'invoice_number' => $invoice->invoice_number,
                'amount' => $amount, 'payment_date' => $on->toDateString(), 'payment_method' => 'cash', 'status' => 'completed', 'created_by' => $this->admin->id]);
        }
        Invoice::whereKey($invoice->id)->update(['status' => 'paid', 'paid_date' => today()]);
        $this->invoice(); // صادرة اليوم

        $p = $this->props($this->admin, '?date='.$day->toDateString());
        $b = $p['boards'];

        $this->assertNotEmpty($p['asOf']);
        $this->assertSame(1, $b['clients']['total']);
        $this->assertSame([$stages[0]->label], collect($b['clients']['pipeline'])->where('count', 1)->pluck('name')->all());
        $this->assertSame(1, $b['clients']['late_follow_ups']);
        $this->assertSame([1, 2], [$b['tasks']['overdue'], $b['tasks']['rows'][0]['overdue_days']]);
        $this->assertEquals([600, 1, 1], [$b['finance']['due_total'], $b['finance']['due_count'], $b['finance']['late_count']]);
        $this->assertCount(1, $b['finance']['payments']);
        $this->assertSame([2, 1, 1], [$b['projects']['total'], $b['projects']['active'], $b['projects']['late']]);
        $this->assertSame(['كان شغالاً'], array_column($b['projects']['rows'], 'name'));
        $this->assertSame(1, $b['projects']['estimated'], 'ما لم يُعدَّل بعد ذلك اليوم حالته مؤكدة');
        $this->assertSame([1, 3], [$b['stock']['low'], $b['stock']['rows'][0]['free']]);

        // اليوم والمستقبل والقيم الخاطئة = اللوحة الحية
        foreach ([today()->toDateString(), today()->addDay()->toDateString(), 'abc', '2026-02-31x'] as $bad) {
            $this->assertArrayNotHasKey('asOf', $this->props($this->admin, '?date='.$bad));
        }
    }

    #[Test]
    public function active_contracts_card_opens_the_tab_that_has_them(): void
    {
        $base = ['subject' => 'عقد', 'title' => 'عقد', 'client_id' => $this->client->id, 'type' => 'service', 'value' => 1, 'start_date' => today(), 'created_by' => $this->admin->id];
        Contract::create($base + ['contract_number' => 'C-1', 'execution_type' => 'cost_plus', 'status' => 'draft']);
        Contract::create($base + ['contract_number' => 'C-2', 'execution_type' => 'boq', 'status' => 'active']);

        $rows = fn (string $url) => array_column($this->get($url)->assertOk()->viewData('page')['props']['contracts']['data'], 'contract_number');

        $this->assertSame(['C-2'], $rows('/work/contracts?status=active'));
        $this->assertSame(['C-1'], $rows('/work/contracts'));
    }

    /** البوابة لا تفتح اللوحة أصلاً (RestrictPortalClient)؛ هذا يحمي الخدمة نفسها. */
    #[Test]
    public function client_without_a_linked_record_gets_no_one_elses_invoices(): void
    {
        $this->invoice();
        $user = User::factory()->create(['status' => 'active', 'role' => 'client', 'tenant_id' => $this->admin->tenant_id]);

        $b = app(\App\Services\Dashboard\DashboardBoardsService::class)->build($user, null, true, true, true, true);

        $this->assertNull($b['clients']);
        $this->assertSame([0, []], [$b['finance']['due_count'], $b['finance']['rows']]);
        $this->assertSame(0, $b['projects']['total']);
    }
}
