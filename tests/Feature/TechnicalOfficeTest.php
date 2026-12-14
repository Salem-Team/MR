<?php

namespace Tests\Feature;

use App\Contracts\StockAvailability;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientMaterial;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TechnicalOfficeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // هذه الاختبارات تتحكم في بدء الرحلة بنفسها
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        \App\Models\Warehouse::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'رئيسي', 'code' => 'W1', 'is_active' => true]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(?User $holder = null, string $stage = 'materials', string $name = 'عميل'): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => $name, 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now()]);

        return $c;
    }

    private function material(Client $c, array $a = []): ClientMaterial
    {
        return ClientMaterial::create($a + ['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0]);
    }

    #[Test]
    public function review_offers_stock_items_for_material_selection(): void
    {
        $me = $this->user('technical_office');
        $client = $this->client($me);
        $warehouse = \App\Models\Warehouse::query()->value('id');
        foreach ([[10, 2], [5, 0]] as [$qty, $reserved]) {
            \App\Models\InventoryItem::create(['warehouse_id' => $warehouse, 'name' => 'أسمنت', 'unit' => 'شيكارة', 'brand' => 'السويس', 'quantity' => $qty, 'reserved_quantity' => $reserved]);
        }

        $items = $this->actingAs($me)->get("/technical-office/{$client->id}", $this->headers())->assertOk()->json('props.stockItems');

        $this->assertEquals([['name' => 'أسمنت', 'unit' => 'شيكارة', 'free' => 13, 'spec' => 'السويس', 'warehouses' => [['id' => $warehouse, 'name' => 'رئيسي', 'free' => 13]]]], $items);
    }

    #[Test]
    public function material_is_checked_and_reserved_in_the_chosen_warehouse_only(): void
    {
        $me = $this->user('technical_office');
        $client = $this->client($me);
        $main = \App\Models\Warehouse::query()->value('id');
        $second = \App\Models\Warehouse::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'فرعي', 'code' => 'W2', 'is_active' => true])->id;
        $a = \App\Models\InventoryItem::create(['warehouse_id' => $main, 'name' => 'أسمنت', 'unit' => 'شيكارة', 'quantity' => 50]);
        $b = \App\Models\InventoryItem::create(['warehouse_id' => $second, 'name' => 'أسمنت', 'unit' => 'شيكارة', 'quantity' => 4]);
        $data = ['warehouse_id' => $second, 'name' => 'أسمنت', 'unit' => 'شيكارة', 'quantity' => 10, 'availability' => 'unavailable'];

        $this->actingAs($me)->post("/technical-office/{$client->id}/materials", $data)->assertSessionHasNoErrors();

        $m = $client->materials()->firstOrFail();
        $this->assertSame(['partial', 4.0, 4.0], [$m->availability, (float) $m->available_qty, (float) $m->reserved_qty]);
        $this->assertSame([0, 4], [(int) $a->fresh()->reserved_quantity, (int) $b->fresh()->reserved_quantity]);

        // تغيير المخزن ينقل الحجز من القديم للجديد
        $this->actingAs($me)->patch("/technical-office/{$client->id}/materials/{$m->id}", ['warehouse_id' => $main] + $data)->assertSessionHasNoErrors();

        $this->assertSame([10, 0], [(int) $a->fresh()->reserved_quantity, (int) $b->fresh()->reserved_quantity]);
        $this->assertSame('available', $m->fresh()->availability);
    }

    #[Test]
    public function overview_counts_only_my_clients(): void
    {
        $me = $this->user('technical_office');
        $mine = $this->client($me);
        $this->material($mine);
        $this->client($me, 'materials', 'لم يبدأ');
        $this->material($this->client($this->user('technical_office'), 'materials', 'غيري'));

        $props = $this->actingAs($me)->get('/technical-office/overview', $this->headers())->assertOk()->json('props');

        $this->assertSame(['requests' => 2, 'not_started' => 1, 'shortages' => 1, 'open_orders' => 0], $props['kpis']);
        $this->assertCount(2, $props['waiting']);
        $this->assertEquals(75, $props['topMissing'][0]['missing']);
    }

    #[Test]
    public function technical_office_cannot_open_crm_client_pages(): void
    {
        $me = $this->user('technical_office');
        $client = $this->client($me);

        $this->actingAs($me)->get('/leads')->assertRedirect('/technical-office');
        $this->actingAs($me)->get('/dashboard')->assertRedirect('/technical-office/overview');
        $this->actingAs($me)->get('/custodies/mine')->assertForbidden();
        $this->actingAs($me)->get("/leads/{$client->id}")->assertRedirect("/technical-office/{$client->id}");
        $this->actingAs($me)->get("/leads/{$client->id}/edit")->assertForbidden();
        $this->actingAs($me)->put("/leads/{$client->id}", ['name' => 'x'])->assertForbidden();
    }

    #[Test]
    public function index_lists_only_my_materials_stage_clients(): void
    {
        $me = $this->user('technical_office');
        $other = $this->user('technical_office');
        $mine = $this->client($me, name: 'عميلي');
        $this->client($other, name: 'عميل غيري');
        $this->client($me, 'visit', 'عميل معاينة');

        $res = $this->actingAs($me, 'web')->get('/technical-office', $this->headers())->assertOk();
        $names = collect($res->json('props.requests'))->pluck('name')->all();
        $this->assertSame(['عميلي'], $names);

        $admin = $this->user('admin');
        $all = collect($this->actingAs($admin, 'web')->get('/technical-office', $this->headers())->json('props.requests'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['عميلي', 'عميل غيري'], $all);
    }

    #[Test]
    public function review_shows_engineer_name_and_files(): void
    {
        $me = $this->user('technical_office');
        $eng = $this->user('site_engineer');
        $c = $this->client($me);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'visit', 'user_id' => $eng->id, 'assigned_at' => now(), 'completed_at' => now()]);
        ClientDocument::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'مخطط', 'filename' => 'a.pdf', 'original_filename' => 'a.pdf', 'file_path' => 'a.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf', 'file_type' => '2d', 'uploaded_by' => $eng->id]);

        $res = $this->actingAs($me, 'web')->get("/technical-office/{$c->id}", $this->headers())->assertOk();
        $this->assertSame($eng->name, $res->json('props.engineer'));
        $this->assertSame('مخطط', $res->json('props.visitFiles.0.name'));
        $this->assertCount(3, $res->json('props.stages'));
    }

    #[Test]
    public function cannot_complete_with_shortage_without_supply_order(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/complete")->assertStatus(422);
        $this->assertNull(ClientAssignment::where('client_id', $c->id)->where('stage', 'materials')->value('completed_at'));
    }

    #[Test]
    public function can_complete_after_supply_order_created(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/complete")->assertRedirect();

        $this->assertNotNull(ClientAssignment::where('client_id', $c->id)->where('stage', 'materials')->value('completed_at'));
    }

    #[Test]
    public function technical_office_completes_materials_via_workflow_route_with_same_shortage_guard(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);

        $this->actingAs($me, 'web')->postJson("/leads/{$c->id}/workflow/complete", ['stage' => 'materials'])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $this->actingAs($me, 'web')->postJson("/leads/{$c->id}/workflow/complete", ['stage' => 'materials'])->assertRedirect();

        $this->assertNotNull(ClientAssignment::where('client_id', $c->id)->where('stage', 'materials')->value('completed_at'));
    }

    #[Test]
    public function supply_order_covers_only_short_items_once(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $short = $this->material($c);
        $ok = $this->material($c, ['name' => 'سيراميك', 'availability' => 'available', 'available_qty' => 75]);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertStatus(422);

        $this->assertSame(1, SupplyOrder::where('client_id', $c->id)->count());
        $this->assertNotNull($short->fresh()->supply_order_id);
        $this->assertNull($ok->fresh()->supply_order_id);
        $this->assertMatchesRegularExpression('/^SO-\d{4}-\d{3}$/', SupplyOrder::first()->number);
    }

    #[Test]
    public function partial_qty_out_of_range_rejected(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $base = ['name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'partial'];

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['available_qty' => 80])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['available_qty' => -1])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['available_qty' => 40])->assertRedirect();
        $this->assertSame(1, ClientMaterial::where('client_id', $c->id)->count());
    }

    #[Test]
    public function uses_stock_availability_when_bound(): void
    {
        $this->app->bind(StockAvailability::class, fn () => new class implements StockAvailability {
            public function availableQty(string $name, ?string $unit, int $tenantId, ?int $warehouseId = null): ?float
            {
                return 30.0;
            }
        });
        $me = $this->user('technical_office');
        $c = $this->client($me);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", ['name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable'])->assertRedirect();

        $m = ClientMaterial::where('client_id', $c->id)->first();
        $this->assertSame('partial', $m->availability);
        $this->assertEquals(30, $m->available_qty);
    }

    #[Test]
    public function shortages_lists_across_clients_with_order_status_tenant_scoped(): void
    {
        $me = $this->user('technical_office');
        $a = $this->client($me, name: 'أ');
        $b = $this->client(null, name: 'ب');
        $this->material($a);
        $this->material($b, ['availability' => 'available', 'available_qty' => 75]);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$a->id}/supply-order")->assertRedirect();

        $foreign = Tenant::create(['name' => 'x', 'slug' => 'x-'.uniqid()]);
        $fc = Client::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'name' => 'غريب', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientMaterial::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'client_id' => $fc->id, 'name' => 'x', 'quantity' => 1, 'unit' => 'u', 'availability' => 'unavailable', 'available_qty' => 0]);

        $rows = $this->actingAs($me, 'web')->get('/technical-office/shortages', $this->headers())->assertOk()->json('props.shortages');
        $this->assertCount(1, $rows);
        $this->assertSame('أ', $rows[0]['client']);
        $this->assertSame('requested', $rows[0]['order_status']);
        $this->assertNotEmpty($rows[0]['order_number']);
    }

    #[Test]
    public function supply_order_can_be_cancelled_or_received(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $m = $this->material($c);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $o = SupplyOrder::first();

        $this->actingAs($me, 'web')->patchJson("/technical-office/supply-orders/{$o->id}", ['status' => 'ordered'])->assertStatus(422);
        $this->actingAs($me, 'web')->patchJson("/technical-office/supply-orders/{$o->id}", ['status' => 'cancelled'])->assertRedirect();
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertNull($m->fresh()->supply_order_id);
    }

    #[Test]
    public function supply_order_can_be_edited_only_while_requested(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $m = $this->material($c);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $o = SupplyOrder::first();
        $url = "/technical-office/supply-orders/{$o->id}";
        $foreign = $this->material($this->client($me));

        $this->actingAs($me, 'web')->putJson($url, ['materials' => [['id' => $foreign->id, 'ordered_qty' => 1]]])->assertStatus(422);
        $this->actingAs($me, 'web')->putJson($url, ['materials' => []])->assertStatus(422);
        $this->actingAs($me, 'web')->putJson($url, ['notes' => 'عاجل', 'materials' => [['id' => $m->id, 'ordered_qty' => 7]]])->assertRedirect();
        $this->assertSame(7.0, $m->fresh()->orderQty());
        $this->assertSame('عاجل', $o->fresh()->notes);

        // بعد اعتماد الدراسة: صاحب الطلب يعدّل الكمية، ولا يزيل خامة، وغيره ممنوع
        ClientAssignment::query()->where('client_id', $c->id)->update(['completed_at' => now()]);
        $this->actingAs($me, 'web')->putJson($url, ['notes' => 'عاجل', 'materials' => [['id' => $m->id, 'ordered_qty' => 7]]])->assertRedirect();
        $extra = $this->material($c, ['name' => 'أسمنت']);
        $this->actingAs($me, 'web')->putJson($url, ['materials' => [['id' => $extra->id, 'ordered_qty' => 1]]])->assertStatus(422);
        $this->actingAs($this->user('technical_office'), 'web')->putJson($url, ['materials' => [['id' => $m->id, 'ordered_qty' => 1]]])->assertForbidden();

        $o->update(['status' => 'ordered']);
        $this->actingAs($me, 'web')->putJson($url, ['materials' => [['id' => $m->id, 'ordered_qty' => 9]]])->assertStatus(422);
        $this->assertSame(7.0, $m->fresh()->orderQty());
    }

    #[Test]
    public function technical_office_response_has_no_prices(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);
        foreach (['2d' => 'مخطط-ظاهر', 'contract' => 'عقد-سري', 'pricing' => 'تسعير-سري', 'invoice' => 'فاتورة-سرية', null => 'بلا-نوع'] as $type => $name) {
            ClientDocument::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => $name, 'filename' => 'a', 'original_filename' => 'a', 'file_path' => 'a', 'file_size' => 1, 'mime_type' => 'application/pdf', 'file_type' => $type ?: null, 'uploaded_by' => $me->id]);
        }
        foreach (['price_quote_sent' => 'عرض سعر 5000 جنيه', 'payment_received' => 'دفعة 2000', 'contract_signed' => 'عقد 90000', 'workflow_updated' => 'فتح مرحلة «العرض والعقد» قيمة 7000'] as $action => $d) {
            ClientActivity::log($c->id, $me->id, $action, $d);
        }
        ClientActivity::log($c->id, $me->id, 'journey_updated', 'تسعير: تم الإنجاز — إجمالي 120000');
        ClientActivity::log($c->id, $me->id, 'journey_updated', 'مقايسة: تم الإنجاز — 4500');
        ClientActivity::log($c->id, $me->id, 'workflow_closed', 'أغلق مرحلة «الخامات»: خسارة');
        ClientActivity::log($c->id, $me->id, 'workflow_updated', 'أعاد تعيين مرحلة «العرض والعقد» إلى المحاسب سامي');
        ClientActivity::log($c->id, $me->id, 'workflow_updated', 'أنهى مرحلة «المعاينة»');

        $res = $this->actingAs($me, 'web')->get("/technical-office/{$c->id}", $this->headers())->assertOk();
        $this->assertSame(['مخطط-ظاهر'], collect($res->json('props.documents'))->pluck('name')->all());
        $descriptions = collect($res->json('props.activities'))->pluck('description')->all();
        $this->assertSame(['أنهى مرحلة «المعاينة»'], $descriptions);
        foreach ($descriptions as $d) {
            $this->assertDoesNotMatchRegularExpression('/عرض|دفعة|عقد|\d{4,}/u', preg_replace('/«المعاينة»/u', '', $d));
        }

        foreach (['/technical-office', "/technical-office/{$c->id}", '/technical-office/shortages'] as $url) {
            $body = strtolower(json_encode($this->actingAs($me, 'web')->get($url, $this->headers())->assertOk()->json('props'), JSON_UNESCAPED_UNICODE));
            foreach (['price', 'contract', 'invoice', 'payment', 'amount', '"offer"', 'سري', 'سرية'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "$url leaks $needle");
            }
        }
    }

    #[Test]
    public function supply_order_status_is_guarded_by_holder(): void
    {
        $me = $this->user('technical_office');
        $other = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $o = SupplyOrder::first();

        $this->actingAs($other, 'web')->patchJson("/technical-office/supply-orders/{$o->id}", ['status' => 'cancelled'])->assertForbidden();
        $this->assertSame('requested', $o->fresh()->status);
        $this->actingAs($this->user('admin'), 'web')->patchJson("/technical-office/supply-orders/{$o->id}", ['status' => 'received'])->assertRedirect();
        $this->assertSame('received', $o->fresh()->status);
    }

    #[Test]
    public function supply_order_number_survives_gaps_and_collisions(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);
        $year = now()->year;
        $other = $this->client(null, name: 'آخر');
        SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $other->id, 'number' => "SO-$year-007", 'status' => 'cancelled', 'requested_by' => $me->id, 'requested_at' => now()]);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();
        $this->assertSame("SO-$year-008", SupplyOrder::where('client_id', $c->id)->value('number'));
    }

    #[Test]
    public function partial_must_be_strictly_between_zero_and_quantity(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $base = ['name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'partial'];
        foreach ([0, 75] as $q) {
            $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['available_qty' => $q])->assertStatus(422);
        }
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base)->assertStatus(422);
    }

    #[Test]
    public function available_and_unavailable_ignore_stale_available_qty(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $base = ['name' => 'جبس', 'quantity' => 75, 'unit' => 'م2'];
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['availability' => 'available', 'available_qty' => 5])->assertRedirect();
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/materials", $base + ['availability' => 'unavailable', 'available_qty' => 500])->assertRedirect();
        $m = ClientMaterial::where('client_id', $c->id)->orderBy('id')->get();
        $this->assertEquals(75, $m[0]->available_qty);
        $this->assertEquals(0, $m[1]->available_qty);
    }

    #[Test]
    public function cannot_complete_without_any_material(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);

        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/complete")->assertStatus(422);
        $this->assertNull(ClientAssignment::where('client_id', $c->id)->value('completed_at'));
    }

    private function foreignClient(): Client
    {
        $foreign = Tenant::create(['name' => 'y', 'slug' => 'y-'.uniqid()]);
        $fc = Client::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'name' => 'غريب', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'client_id' => $fc->id, 'stage' => 'materials', 'user_id' => null, 'assigned_at' => now()]);

        return $fc;
    }

    #[Test]
    public function index_add_creates_first_material_for_existing_client_and_redirects(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $clients = Client::count();
        $assignments = ClientAssignment::count();

        $this->actingAs($me, 'web')->postJson('/technical-office', ['client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'partial', 'available_qty' => 30])
            ->assertRedirect("/technical-office/{$c->id}");

        $m = ClientMaterial::where('client_id', $c->id)->sole();
        $this->assertSame('partial', $m->availability);
        $this->assertSame($clients, Client::count());
        $this->assertSame($assignments, ClientAssignment::count());
    }

    #[Test]
    public function index_add_guards_and_validation(): void
    {
        $me = $this->user('technical_office');
        $other = $this->user('technical_office');
        $c = $this->client($me);
        $visit = $this->client($me, 'visit');
        $has = $this->client($me);
        $this->material($has);
        $body = ['name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable'];

        $this->actingAs($other, 'web')->postJson('/technical-office', $body + ['client_id' => $c->id])->assertForbidden();
        $this->actingAs($this->user('sales'), 'web')->postJson('/technical-office', $body + ['client_id' => $c->id])->assertForbidden();
        $this->actingAs($me, 'web')->postJson('/technical-office', $body + ['client_id' => $visit->id])->assertForbidden();
        $this->actingAs($me, 'web')->postJson('/technical-office', $body + ['client_id' => $this->foreignClient()->id])->assertNotFound();
        $this->actingAs($me, 'web')->postJson('/technical-office', $body + ['client_id' => $has->id])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson('/technical-office', ['client_id' => $c->id, 'quantity' => 0])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson('/technical-office', [])->assertStatus(422);
        $this->assertSame(1, ClientMaterial::count());

        $this->actingAs($this->user('admin'), 'web')->postJson('/technical-office', $body + ['client_id' => $c->id])->assertRedirect();
    }

    #[Test]
    public function index_and_shortages_expose_only_id_name_for_eligible_clients(): void
    {
        $me = $this->user('technical_office');
        $mine = $this->client($me, name: 'عميلي');
        $with = $this->client($me, name: 'له خامات');
        $this->material($with);
        $this->client($this->user('technical_office'), name: 'غيري');
        $this->client($me, 'visit', 'معاينة');

        $e = $this->actingAs($me, 'web')->get('/technical-office', $this->headers())->assertOk()->json('props.eligible');
        $this->assertSame([['id' => $mine->id, 'name' => 'عميلي']], $e);
        $c = $this->actingAs($me, 'web')->get('/technical-office/shortages', $this->headers())->assertOk()->json('props.clients');
        $this->assertEqualsCanonicalizing(['عميلي', 'له خامات'], collect($c)->pluck('name')->all());
        $this->assertSame(['id', 'name'], array_keys($c[0]));
    }

    #[Test]
    public function supply_order_from_add_dialog_covers_only_selected_short_unordered_ids(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $a = $this->material($c);
        $b = $this->material($c, ['name' => 'سيراميك', 'availability' => 'partial', 'available_qty' => 25]);
        $done = $this->material($c, ['name' => 'دهان', 'availability' => 'available', 'available_qty' => 75]);
        $url = "/technical-office/{$c->id}/supply-order";

        $this->actingAs($me, 'web')->postJson($url, ['materials' => [$done->id]])->assertStatus(422);
        $this->actingAs($me, 'web')->postJson($url, ['materials' => [$b->id, 99999]])->assertStatus(422);
        $this->assertSame(0, SupplyOrder::count());

        $this->actingAs($me, 'web')->postJson($url, ['materials' => [$b->id]])->assertRedirect();
        $this->assertSame(1, SupplyOrder::count());
        $this->assertNotNull($b->fresh()->supply_order_id);
        $this->assertNull($a->fresh()->supply_order_id);
        $this->actingAs($this->user('technical_office'), 'web')->postJson($url, ['materials' => [$a->id]])->assertForbidden();
        $this->actingAs($me, 'web')->postJson($url, ['materials' => [$b->id]])->assertStatus(422);
    }

    #[Test]
    public function shortage_add_derives_availability_and_updates_existing(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $base = ['client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2'];

        $this->actingAs($me, 'web')->postJson('/technical-office/shortages', $base + ['available_qty' => 0])->assertRedirect();
        $this->assertSame('unavailable', ClientMaterial::where('client_id', $c->id)->sole()->availability);
        $this->actingAs($me, 'web')->postJson('/technical-office/shortages', $base + ['available_qty' => 30])->assertRedirect();
        $m = ClientMaterial::where('client_id', $c->id)->sole();
        $this->assertSame('partial', $m->availability);
        $this->assertEquals(30, $m->available_qty);
    }

    #[Test]
    public function shortage_add_guards_and_validation(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $base = ['client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'available_qty' => 10];

        foreach ([75, 80, -1] as $q) {
            $this->actingAs($me, 'web')->postJson('/technical-office/shortages', ['available_qty' => $q] + $base)->assertStatus(422);
        }
        $this->actingAs($me, 'web')->postJson('/technical-office/shortages', ['name' => ''] + $base)->assertStatus(422);
        $this->actingAs($this->user('technical_office'), 'web')->postJson('/technical-office/shortages', $base)->assertForbidden();
        $this->actingAs($this->user('sales'), 'web')->postJson('/technical-office/shortages', $base)->assertForbidden();
        $this->actingAs($me, 'web')->postJson('/technical-office/shortages', ['client_id' => $this->foreignClient()->id] + $base)->assertNotFound();
        $this->assertSame(0, ClientMaterial::count());
        $this->actingAs($this->user('admin'), 'web')->postJson('/technical-office/shortages', $base)->assertRedirect();
    }

    #[Test]
    public function shortage_add_rejects_material_already_on_supply_order(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $this->material($c);
        $this->actingAs($me, 'web')->postJson("/technical-office/{$c->id}/supply-order")->assertRedirect();

        $this->actingAs($me, 'web')->postJson('/technical-office/shortages', ['client_id' => $c->id, 'name' => 'جبس', 'quantity' => 100, 'unit' => 'م2', 'available_qty' => 10])->assertStatus(422);
        $this->assertEquals(75, ClientMaterial::where('client_id', $c->id)->sole()->quantity);
    }

    #[Test]
    public function update_without_note_key_keeps_existing_note(): void
    {
        $me = $this->user('technical_office');
        $c = $this->client($me);
        $m = $this->material($c, ['note' => 'مهم']);

        $this->actingAs($me, 'web')->patchJson("/technical-office/{$c->id}/materials/{$m->id}", ['name' => 'جبس', 'quantity' => 80, 'unit' => 'م2', 'availability' => 'unavailable'])->assertRedirect();
        $this->assertSame('مهم', $m->fresh()->note);
        $this->assertEquals(80, $m->fresh()->quantity);
    }

    #[Test]
    public function other_roles_get_403(): void
    {
        foreach (['moderator', 'sales', 'site_engineer'] as $role) {
            $this->actingAs($this->user($role), 'web')->get('/technical-office', $this->headers())->assertForbidden();
        }
    }
}
