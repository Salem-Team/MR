<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientStageCustomisationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function tenant(): int
    {
        return (int) Tenant::query()->value('id');
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant(), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function user(string $slug): User
    {
        $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $this->tenant()]);
        $u->syncRoles([Role::where('slug', $slug)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    /** ترتيب الافتراضي مع تقديم $first على $second. */
    private function swapped(string $first, string $second): array
    {
        $keys = array_keys(WorkflowStage::flow($this->tenant()));
        $i = array_search($second, $keys, true);
        $j = array_search($first, $keys, true);
        [$keys[$i], $keys[$j]] = [$first, $second];

        return $keys;
    }

    #[Test]
    public function one_clients_names_and_order_do_not_touch_others_and_completion_follows_them(): void
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->client(), $this->client()];
        $default = array_keys(WorkflowStage::flow($this->tenant()));
        $order = $this->swapped('visit', 'booking');

        $this->actingAs($admin)->put("/leads/{$a->id}/workflow/stages/booking", ['name' => 'الموعد'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/leads/{$a->id}/workflow/stages/order", ['keys' => $order])->assertSessionHasNoErrors();

        $this->assertSame($order, array_keys(WorkflowStage::forClient($a->fresh())));
        $this->assertSame('الموعد', WorkflowStage::forClient($a->fresh())['booking']['name']);
        $this->assertSame($default, array_keys(WorkflowStage::forClient($b->fresh())));
        $this->assertSame($default, array_keys(WorkflowStage::flow($this->tenant())));
        $this->assertSame('اتفاق على معاينة', WorkflowStage::forClient($b->fresh())['booking']['name']);
        $this->assertSame('اتفاق على معاينة', WorkflowStage::label($this->tenant(), 'booking'));

        $workflow = app(ClientWorkflowService::class);
        foreach ([[$a, 'visit'], [$b, 'booking']] as [$client, $next]) {
            $client->forceFill(['phone' => '0100000000'.$client->id % 10, 'unit_type' => 'شقة', 'unit_location' => 'المعادي', 'is_qualified' => true])->saveQuietly();
            ClientAssignment::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'stage' => 'data', 'user_id' => $admin->id, 'assigned_at' => now()]);
            $this->assertSame($next, $workflow->complete($client->fresh(), $admin)->stage);
        }
        $this->actingAs($admin)->get(route('clients.show', $a))->assertOk();

        // ما وصل له العميل لا يتحرك ولا تتقدم قبله مرحلة
        $ahead = $order;
        array_splice($ahead, 1, 0, array_splice($ahead, 3, 1));
        foreach ([$default, $ahead] as $bad) {
            $this->actingAs($admin)->post("/leads/{$a->id}/workflow/stages/order", ['keys' => $bad])->assertSessionHasErrors('stage');
        }
        $this->assertSame($order, array_keys(WorkflowStage::forClient($a->fresh())));
    }

    #[Test]
    public function adding_deleting_and_merging_stay_with_the_one_client(): void
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->client(), $this->client()];
        $this->actingAs($admin);
        $url = fn (Client $c, string $path = '') => "/leads/{$c->id}/workflow/stages{$path}";
        $active = fn (Client $c) => array_keys(array_filter(WorkflowStage::forClient($c->fresh()), fn (array $s) => $s['active']));
        $default = $active($b);

        $this->post($url($a), ['name' => 'استلام', 'role' => 'sales', 'fields' => [['label' => 'قائمة', 'type' => 'choice', 'state' => 'required']]])->assertSessionHasErrors('fields.0.options');
        $this->post($url($a), ['name' => 'استلام', 'role' => 'sales', 'fields' => [['label' => 'دفعة', 'type' => 'money', 'state' => 'required']]])->assertSessionHasNoErrors();
        $key = WorkflowStage::query()->where('client_id', $a->id)->value('key');
        $this->assertSame([...$default, $key], $active($a));
        $this->assertSame('دفعة', WorkflowStage::forClient($a)[$key]['fields'][0]['label']);
        $this->assertSame($default, $active($b));
        $this->assertSame($default, array_keys(WorkflowStage::flow($this->tenant())));

        // عميل آخر لا يصل لها، والاسم نفسه متاح له
        $this->put($url($b, "/{$key}"), ['name' => 'اختراق', 'role' => 'sales'])->assertNotFound();
        $this->delete($url($b, "/{$key}"))->assertNotFound();
        $this->post($url($b), ['key' => $key])->assertNotFound();
        $this->post($url($b), ['name' => 'استلام', 'role' => 'sales'])->assertSessionHasNoErrors();
        $this->post($url($a), ['name' => 'استلام', 'role' => 'sales'])->assertSessionHasErrors('name');
        $before = $active($b);

        // حذف ودمج مرحلة أساسية، وعميل ب واقف فيها
        ClientAssignment::create(['tenant_id' => $b->tenant_id, 'client_id' => $b->id, 'stage' => 'booking', 'user_id' => $admin->id, 'assigned_at' => now()]);
        $this->delete($url($a, '/materials'))->assertSessionHasNoErrors();
        $this->delete($url($a, '/meeting'), ['merge_into' => 'design2d'])->assertSessionHasNoErrors();
        $this->put($url($a, '/visit'), ['name' => 'زيارة', 'icon' => 'tabler-camera'])->assertSessionHasNoErrors();
        $this->assertSame(array_values(array_diff([...$default, $key], ['materials', 'meeting'])), $active($a));
        $this->assertSame(['meeting'], WorkflowStage::mergedKeys($a->fresh(), 'design2d'));
        $this->assertSame($before, $active($b));
        $this->assertSame([], WorkflowStage::mergedKeys($b->fresh(), 'design2d'));
        $this->assertNull(WorkflowStage::forClient($b->fresh())['visit']['icon']);
        $this->assertSame('booking', $b->assignments()->whereNull('completed_at')->value('stage'));

        $this->post($url($a), ['key' => 'materials'])->assertSessionHasNoErrors();
        $this->assertContains('materials', $active($a));
        $this->get(route('clients.show', $a))->assertOk();
        $this->get(route('clients.show', $b))->assertOk();

        // الإعدادات: مراحل العميل المختار فقط، والمشتركة بلا مراحل العملاء
        $this->get("/system/settings/stage-fields?client={$a->id}")->assertInertia(function ($p) use ($a, $key) {
            // كل مراحل العميل: المشتركة للقراءة ثم الخاصة به، بحقولها
            $stages = collect($p->toArray()['props']['stages']);
            $active = array_keys(array_filter(WorkflowStage::forClient($a->fresh()), fn (array $s) => $s['active']));
            $this->assertSame($active, $stages->pluck('key')->all());
            $this->assertTrue($stages->firstWhere('key', 'data')['shared']);
            $this->assertFalse($stages->firstWhere('key', $key)['shared']);
            $this->assertIsArray($stages->firstWhere('key', 'data')['fields']);
            $p->where('client.id', $a->id)->where('frozen', 1);
        });

        // ترتيب من صفحة الإعدادات لعميل واحد، وما وصل له لا يتحرك
        $order = $active($a);
        [$order[1], $order[2]] = [$order[2], $order[1]];
        $this->post($url($a, '/order'), ['keys' => $order])->assertSessionHasNoErrors();
        $this->assertSame($order, $active($a));
        $reached = $active($b);
        [$reached[1], $reached[2]] = [$reached[2], $reached[1]];
        $this->post($url($b, '/order'), ['keys' => $reached])->assertSessionHasErrors('stage');
        $this->get("/system/settings/stage-fields?client={$b->id}")->assertInertia(fn ($p) => $p->where('frozen', array_search('booking', $active($b)) + 1));
        $this->get('/system/settings/stage-fields')->assertInertia(fn ($p) => $p->has('stages', count($default)));
    }

    #[Test]
    public function an_own_stage_before_booking_keeps_the_client_a_lead(): void
    {
        $admin = $this->user('admin');
        $client = $this->client();
        $this->actingAs($admin)->post("/leads/{$client->id}/workflow/stages", ['name' => 'مكالمة', 'role' => 'sales'])->assertSessionHasNoErrors();
        $key = WorkflowStage::query()->where('client_id', $client->id)->value('key');
        $keys = array_keys(WorkflowStage::forClient($client->fresh()));
        $this->post("/leads/{$client->id}/workflow/stages/order", ['keys' => ['data', $key, ...array_values(array_diff($keys, ['data', $key]))]])->assertSessionHasNoErrors();
        ClientAssignment::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'stage' => $key, 'user_id' => $admin->id, 'assigned_at' => now()]);
        $this->assertTrue(\App\Services\ClientService::isPotential($client));

        // تغيير الترتيب الافتراضي لا يحركها من مكانها
        $this->post('/system/settings/stage-fields-order', ['keys' => $this->swapped('meeting', 'design2d')])->assertSessionHasNoErrors();
        WorkflowStage::forgetCache($this->tenant());
        $this->assertTrue(\App\Services\ClientService::isPotential($client));
    }

    #[Test]
    public function the_settings_default_applies_to_clients_without_their_own(): void
    {
        $admin = $this->user('admin');
        $client = $this->client();
        $order = $this->swapped('meeting', 'design2d');

        $this->actingAs($admin)->put('/system/settings/stage-fields/booking/name', ['name' => 'الحجز'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/system/settings/stage-fields-order', ['keys' => $order])->assertSessionHasNoErrors();

        WorkflowStage::forgetCache($this->tenant());
        $this->assertSame($order, array_keys(WorkflowStage::forClient($client->fresh())));
        $this->assertSame('الحجز', WorkflowStage::forClient($client->fresh())['booking']['name']);
    }

    #[Test]
    public function without_the_permission_it_is_forbidden(): void
    {
        $client = $this->client();
        $sales = $this->user('sales');
        $client->forceFill(['assigned_to' => $sales->id])->saveQuietly();
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($sales)->put("/leads/{$client->id}/workflow/stages/booking", ['name' => 'الموعد'], $headers)->assertForbidden();
        $this->actingAs($sales)->post("/leads/{$client->id}/workflow/stages/order", ['keys' => ['data']], $headers)->assertForbidden();
        $this->actingAs($sales)->put('/system/settings/stage-fields/booking/name', ['name' => 'الموعد'], $headers)->assertForbidden();
        $this->actingAs($sales)->post('/system/settings/stage-fields-order', ['keys' => ['data']], $headers)->assertForbidden();
        $this->assertNull($client->fresh()->stage_overrides);
    }
}
