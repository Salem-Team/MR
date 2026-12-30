<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ClientWorkflowService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FillsInspectionCard;
use Tests\TestCase;

/** رحلة العميل كاملة من الخامات (المكتب الفني) إلى المخزون والمالية حتى العرض والعقد. */
class ClientLifecycleInventoryTest extends TestCase
{
    use FillsInspectionCard;

    use \Tests\Concerns\MakesDepartmentManager;

    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class); // الاستلام بسعر يرحّل قيد المخزون
        \App\Models\Finance\ChartOfAccount::query()->withoutGlobalScopes()->update(["tenant_id" => Tenant::query()->value("id")]);
    }

    private function user(string $slug): User
    {
        $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $this->tenant]);
        $u->syncRoles([Role::where('slug', $slug)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function mat(string $name, float $qty, string $unit = 'م2'): array
    {
        return ['name' => $name, 'quantity' => $qty, 'unit' => $unit, 'availability' => 'unavailable', 'available_qty' => 0];
    }

    #[Test]
    public function full_lifecycle_with_technical_office_and_inventory(): void
    {
        $wh = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W1', 'is_active' => true]);
        $stocked = InventoryItem::create(['warehouse_id' => $wh->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 50]);
        $admin = $this->user('admin');
        $mod = $this->user('moderator');
        $sales = $this->user('sales');
        $eng = $this->makeManager($this->user('site_engineer'), 'technical_office'); $eng->forceFill(['areas' => ['التجمع']])->save();
        $tech = $this->user('technical_office');
        $fin = $this->user('accountant');
        $wf = app(ClientWorkflowService::class);

        // 1) ليد جديد -> بيانات (gate: التأهيل والبيانات)
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'ليد', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        $wf->start($c);
        $this->actingAs($mod, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'data'])->assertStatus(422);
        $c->forceFill(['unit_type' => 'شقة', 'unit_location' => 'التجمع'])->save();
        $c->qualify($admin->id);
        $this->actingAs($mod, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'data'])->assertSessionHasNoErrors();

        // 2) حجز معاينة (gate: تاريخ المعاينة)
        $this->actingAs($sales, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'booking'])->assertStatus(422);
        $this->actingAs($sales, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'booking', 'visit_at' => '2027-02-01 10:00'])->assertSessionHasNoErrors();

        // 3) المعاينة (gate: الرسوم) ثم تصميم 2D (gate: موافقة العميل)
        $this->actingAs($eng, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'visit'])->assertStatus(422);
        $wf->waiveVisitFee($c, $admin);
        $this->fillCard($c);
        $this->actingAs($eng, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'visit'])->assertSessionHasNoErrors();
        $this->actingAs($eng, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'design2d'])->assertStatus(422);
        ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $this->tenant, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => '2d', 'review_status' => 'approved', 'uploaded_by' => $eng->id]);
        $this->actingAs($eng, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'design2d'])->assertSessionHasNoErrors();

        // اجتماع المالك (gate: الموعد وطريقة التسعير)
        $this->actingAs($admin, 'web')->post("/leads/{$c->id}/workflow/meeting", ['meeting_at' => '2027-02-05 10:00', 'held' => true, 'cost_type' => 'boq'])->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'meeting'])->assertSessionHasNoErrors();

        // سعر 3D ثم تصميمه (gate: الدفع ثم موافقة العميل)
        \App\Models\Finance\FiscalPeriod::create(['tenant_id' => $c->tenant_id, 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $wf->recordPrice3d($c, 100, $admin);
        $wf->payPrice3d($c, 100, $admin);
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'price3d'])->assertSessionHasNoErrors();
        ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $c->tenant_id, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => 'تصميم 3D', 'review_status' => 'approved', 'uploaded_by' => $eng->id]);
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'design3d'])->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'shop_drawing'])->assertSessionHasNoErrors();

        // مدير المكتب الفني يوزع حصر الكمية على موظف المكتب الفني
        $this->actingAs($eng, 'web')->postJson(route('clients.workflow.reassign', $c), ['user_id' => $tech->id])->assertSessionHasNoErrors();

        // 4) الخامات: المكتب الفني (gate: خامة واحدة على الأقل ثم ربط الناقص بأمر)
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/complete")->assertSessionHasErrors('stage');
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/materials", $this->mat('جبس', 20))->assertSessionHasNoErrors();
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/materials", $this->mat('بلاط', 30))->assertSessionHasNoErrors();
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/materials", ['name' => 'x'])->assertSessionHasErrors(['quantity', 'unit']);

        $gypsum = ClientMaterial::where('name', 'جبس')->first();
        $tile = ClientMaterial::where('name', 'بلاط')->first();
        $this->assertSame('available', $gypsum->availability); // المخزون يحدد التوفر
        $this->assertSame(20, (int) $gypsum->reserved_qty);
        $this->assertSame(20, $stocked->fresh()->reserved_quantity);
        $this->assertSame('unavailable', $tile->availability); // لا صنف مطابق
        $this->assertSame(0, StockMovement::count()); // الحجز لا يولّد حركة

        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/complete")->assertSessionHasErrors('stage'); // ناقص بدون أمر

        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/supply-order")->assertSessionHasNoErrors();
        $order = SupplyOrder::firstOrFail();
        $this->assertSame($order->id, $tile->fresh()->supply_order_id);
        $this->assertNull($gypsum->fresh()->supply_order_id);
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/supply-order")->assertSessionHasErrors('materials'); // لا ناقص بلا أمر

        // المكتب الفني يكمل المرحلة (الأمر مربوط) فتنتقل للعرض والعقد
        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/complete")->assertRedirect('/technical-office');
        $this->assertSame(['boq_pricing'], ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->pluck('stage')->all());

        // 5) المالية: بدء الشراء ثم الاستلام (لا استلام قبل الشراء، ولا للمكتب الفني)
        $this->actingAs($tech, 'web')->patchJson("/finance/supply-orders/{$order->id}/order")->assertForbidden();
        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$order->id}/receive")->assertSessionHasErrors('status');
        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$order->id}/order")->assertSessionHasNoErrors();
        $this->assertSame(0, StockMovement::count());
        $form = ['supplier_id' => \App\Models\Supplier::create(['tenant_id' => $c->tenant_id, 'name' => 'مورد'])->id, 'unit_costs' => ClientMaterial::where('supply_order_id', $order->id)->pluck('id')->mapWithKeys(fn ($id) => [$id => 10])->all()];
        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$order->id}/receive", $form)->assertSessionHasNoErrors();

        // 6) المخزون بعد الاستلام: صنف جديد بالكمية، حركة واحدة، الخامة متوفرة ومحجوزة
        $new = InventoryItem::where('name', 'بلاط')->firstOrFail();
        $this->assertSame(30, $new->quantity);
        $this->assertSame(30, $new->reserved_quantity);
        $this->assertSame(1, StockMovement::count());
        $this->assertSame('available', $tile->fresh()->availability);
        $this->assertSame(50, $stocked->fresh()->quantity);
        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$order->id}/receive")->assertSessionHasErrors('status');
        $this->assertSame(1, StockMovement::count()); // لا إدخال مكرر

        $boq = \App\Models\ClientBoq::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'status' => 'draft']);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'g', 'description' => 'd', 'unit' => 'م2', 'qty' => 1, 'unit_price' => 100]);
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'boq_pricing'])->assertSessionHasNoErrors();

        // 7) العرض والعقد (gate: عرض سعر وتأكيد إرسال)
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'offer'])->assertStatus(422);
        \Illuminate\Support\Facades\DB::table('price_quotes')->insert(['tenant_id' => $this->tenant, 'quote_number' => 'Q-1', 'client_id' => $c->id, 'client_name' => 'x', 'total' => 100, 'quote_date' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'offer'])->assertStatus(422); // لم يؤكد الإرسال
        // عميل المقايسة يُرسل له العقد لا عرض السعر
        $this->actingAs($admin, 'web')->post(route('work.boq-contract.start', $c))->assertRedirect();
        $this->actingAs($admin, 'web')->post(route('clients.workflow.offer-sent', $c))->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')->postJson(route('clients.workflow.complete', $c), ['stage' => 'offer'])->assertSessionHasNoErrors();
        $this->assertSame(0, ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->count());
        $this->assertSame(1, StockMovement::count()); // لا خصم مخزون في أي مرحلة (قرار منتج مفتوح)
    }
}
