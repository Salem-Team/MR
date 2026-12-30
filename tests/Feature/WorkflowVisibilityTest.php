<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowVisibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    /** $permsFrom: يمنح صلاحيات دور آخر لاختبار الحجب حتى مع وجود الصلاحية. */
    private function user(string $role, ?string $permsFrom = null): User
    {
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $permsFrom ?? $role)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(?User $holder = null): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $c->forceFill(['assigned_to' => $holder?->id])->saveQuietly();

        return $c;
    }

    private function row(Client $c, string $stage, ?User $holder, bool $done = false): ClientAssignment
    {
        return ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now(), 'completed_at' => $done ? now() : null]);
    }

    private function show(User $u, Client $c): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($u, 'web')->getJson(route('clients.show', $c), $this->headers());
    }

    #[Test]
    public function engineer_sees_only_current_and_past_assignments(): void
    {
        $eng = $this->user('site_engineer');
        $past = $this->client();
        $this->row($past, 'visit', $eng, true);
        $current = $this->client();
        $this->row($current, 'visit', $eng);
        $other = $this->client();

        $this->show($eng, $past)->assertOk();
        $this->show($eng, $current)->assertOk();
        $this->show($eng, $other)->assertForbidden();
        $this->assertEqualsCanonicalizing([$past->id, $current->id], Client::query()->whereAccessibleToEmployeeViaProjects($eng)->pluck('id')->all());
    }

    #[Test]
    public function moderator_still_sees_all(): void
    {
        $mod = $this->user('moderator');
        $this->show($mod, $this->client())->assertOk();
    }

    #[Test]
    public function money_blind_roles_get_403_on_quote_and_contract_urls(): void
    {
        foreach (['moderator', 'sales', 'site_engineer', 'technical_office'] as $role) {
            // صلاحيات المحاسب مع دور أعمى مالياً: الحجب لا يعتمد على غياب الصلاحية
            $u = $this->user($role, 'accountant');
            // عرض السعر بصلاحيته (finance.price_quotes.view) فيفتح مع صلاحيات المحاسب؛ الباقي محجوب
            foreach (['finance.invoices.index', 'finance.payments.index', 'work.contracts.index'] as $name) {
                $this->actingAs($u, 'web')->get(route($name))->assertForbidden();
            }
        }
    }

    #[Test]
    public function money_blind_show_props_have_no_money_keys(): void
    {
        $u = $this->user('sales', 'accountant');
        $c = $this->client($u);
        $this->row($c, 'booking', $u);

        $props = $this->show($u, $c)->assertOk()->json('props');
        foreach (['estimates', 'deals', 'contracts', 'invoices', 'payments'] as $key) {
            $this->assertArrayNotHasKey($key, $props, $key);
        }
    }

    #[Test]
    public function money_blind_never_sees_offer_stage_rows_steps_or_activities(): void
    {
        $tech = $this->user('technical_office');
        $c = $this->client($tech);
        $this->row($c, 'materials', $tech);
        $this->row($c, 'offer', null);
        ClientActivity::log($c->id, $tech->id, 'workflow_updated', 'فتح مرحلة «العرض» بلا مسؤول');
        ClientActivity::log($c->id, $tech->id, 'workflow_updated', 'أنهى مرحلة «الخامات»');
        ClientActivity::log($c->id, $tech->id, 'contract_created', 'إنشاء عقد 5000');
        ClientActivity::log($c->id, $tech->id, 'invoice_created', 'إنشاء فاتورة 5000');
        ClientActivity::log($c->id, $tech->id, 'price_quote_sent', 'عرض سعر 5000 جنيه');
        ClientActivity::log($c->id, $tech->id, 'payment_received', 'دفعة 2000');
        ClientActivity::log($c->id, $tech->id, 'contract_signed', 'عقد 90000');
        ClientActivity::log($c->id, $tech->id, 'journey_updated', 'تسعير: تم الإنجاز — إجمالي 120000');
        ClientActivity::log($c->id, $tech->id, 'journey_updated', 'مقايسة: تم الإنجاز — 4500');
        ClientActivity::log($c->id, $tech->id, 'journey_updated', 'معاينة: تم الإنجاز');
        foreach (['site_visit' => 'تمت المعاينة', 'pricing' => 'إجمالي 120000', 'boq' => '4500'] as $stage => $note) {
            \App\Models\ClientJourneyStage::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'note' => $note]);
        }

        // المكتب الفني يتحول من صفحة العميل إلى صفحته، ولا تحمل صفحته أي مبالغ أو مستندات مالية
        $this->show($tech, $c)->assertRedirect("/technical-office/{$c->id}");
        $props = $this->actingAs($tech, 'web')->getJson("/technical-office/{$c->id}", $this->headers())->assertOk()->json('props');
        $this->assertSame(['أنهى مرحلة «الخامات»'], array_column($props['activities'], 'description'));
        $page = json_encode(array_intersect_key($props, array_flip(['client', 'activities', 'documents', 'visitFiles', 'materials', 'supplyOrders', 'stages'])), JSON_UNESCAPED_UNICODE);
        foreach (['عرض سعر', 'دفعة', 'عقد', 'فاتورة', 'إجمالي', '120000', '90000', '4500'] as $money) {
            $this->assertStringNotContainsString($money, $page, $money);
        }

        $acc = $this->user('accountant');
        $props = $this->show($acc, $c)->assertOk()->json('props');
        $this->assertContains('offer', array_column($props['workflow']['steps'], 'key'));
        $descriptions = array_column($props['activities'], 'description');
        $this->assertContains('عرض سعر 5000 جنيه', $descriptions);
        $this->assertContains('دفعة 2000', $descriptions);
        $this->assertContains('عقد 90000', $descriptions);
        $this->assertContains('تسعير: تم الإنجاز — إجمالي 120000', $descriptions);
        $this->assertContains('مقايسة: تم الإنجاز — 4500', $descriptions);
        $this->assertCount(10, $descriptions);
        $this->assertContains('pricing', array_column($props['journey'], 'key'));
        $this->assertContains('boq', array_column($props['journey'], 'key'));
        $this->assertContains('إجمالي 120000', array_column($props['journey'], 'note'));
    }

    #[Test]
    public function technical_office_sees_stages_up_to_materials_only(): void
    {
        $this->assertSame(['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials'], app(ClientWorkflowService::class)->visibleStages($this->user('technical_office')));
        $this->assertSame(['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials', 'boq_pricing', 'offer'], app(ClientWorkflowService::class)->visibleStages($this->user('accountant')));
    }

    #[Test]
    public function accountant_sees_quotes_and_contracts(): void
    {
        $acc = $this->user('accountant');
        $this->actingAs($acc, 'web')->get(route('finance.price-quotes.index'))->assertOk();
        $this->actingAs($acc, 'web')->get(route('work.contracts.index'))->assertOk();
        $props = $this->show($acc, $this->client())->assertOk()->json('props');
        $this->assertArrayHasKey('contracts', $props);
        $this->assertArrayHasKey('invoices', $props);
        $this->assertArrayHasKey('priceQuotes', $props);
    }

    #[Test]
    public function manager_unchanged(): void
    {
        $mgr = $this->user('manager');
        $this->actingAs($mgr, 'web')->get(route('finance.price-quotes.index'))->assertOk();
        $props = $this->show($mgr, $this->client())->assertOk()->json('props');
        $this->assertArrayHasKey('contracts', $props);
        $this->assertArrayHasKey('invoices', $props);
    }
}
