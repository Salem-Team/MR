<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ModuleSetting;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StageFieldsBuilderTest extends TestCase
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

    private function user(string $slug): User
    {
        $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $this->tenant()]);
        $u->syncRoles([Role::where('slug', $slug)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function stages(): array
    {
        WorkflowStage::forgetCache($this->tenant());

        return WorkflowStage::allFor($this->tenant());
    }

    #[Test]
    public function global_add_goes_to_the_end_of_every_journey_and_needs_the_add_permission(): void
    {
        $sales = $this->user('sales');
        $sales->ensureDirectPermission('clients.stages.edit');
        $sales->clearPermissionSlugsCache();
        $this->actingAs($sales)->postJson('/system/settings/stage-fields', ['name' => 'مراجعة', 'role' => 'sales'])->assertForbidden();

        $this->actingAs($this->user('admin'))->post('/system/settings/stage-fields', ['name' => 'مراجعة', 'role' => 'sales'])->assertSessionHasNoErrors();

        $last = collect($this->stages())->last();
        $this->assertSame(['مراجعة', null, true], [$last['name'], $last['client_id'], $last['active']]);
    }

    #[Test]
    public function a_base_stage_is_deleted_for_everyone_and_restored_by_its_name(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->delete('/system/settings/stage-fields/meeting')->assertSessionHasNoErrors();
        $this->assertFalse($this->stages()['meeting']['active']);

        $count = count($this->stages());
        $this->post('/system/settings/stage-fields', ['name' => ClientWorkflowService::LABELS['meeting']])->assertSessionHasNoErrors();
        $this->assertTrue($this->stages()['meeting']['active']);
        $this->assertCount($count, $this->stages());

        $this->delete('/system/settings/stage-fields/data')->assertSessionHasErrors('stage');
        $this->assertSame('booking', ModuleSetting::get('crm.client_stage'));
        $this->delete('/system/settings/stage-fields/booking')->assertSessionHasErrors('stage');
    }

    #[Test]
    public function a_journey_cannot_start_at_a_deleted_stage(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->delete('/system/settings/stage-fields/meeting')->assertSessionHasNoErrors();
        $client = Client::create(['tenant_id' => $this->tenant(), 'name' => 'عميل', 'email' => 'a@example.com', 'status' => 'prospect']);

        try {
            app(ClientWorkflowService::class)->start($client, null, '2d');
            $this->fail('بدأت الرحلة في مرحلة محذوفة');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entry', $e->errors());
        }
        $this->assertSame(0, $client->assignments()->count());
        $this->post('/leads', ['name' => 'جديد', 'phone' => '01000000009', 'status' => 'prospect', 'journey_entry' => '2d', 'unit_type' => 'شقة', 'unit_location' => 'الرياض', 'unit_finishing' => 'على الطوب', 'unit_area' => '120'])->assertSessionHasErrors('journey_entry');
    }

    #[Test]
    public function changing_a_field_type_gets_a_new_id_except_for_money(): void
    {
        $this->actingAs($this->user('admin'));
        $save = function (array $fields) {
            $this->put('/system/settings/stage-fields/materials', ['fields' => $fields, 'conditions' => []])->assertSessionHasNoErrors();

            return $this->stages()['materials']['fields'];
        };
        [$text, $money] = $save([
            ['label' => 'أ', 'type' => 'text', 'state' => 'optional'],
            ['label' => 'ب', 'type' => 'money', 'state' => 'optional'],
        ]);

        [$changed, $locked] = $save([['id' => $text['id'], 'label' => 'أ', 'type' => 'number', 'state' => 'optional'], ['id' => $money['id'], 'label' => 'ب', 'type' => 'text', 'state' => 'optional']]);

        $this->assertSame('number', $changed['type']);
        $this->assertNotSame($text['id'], $changed['id']);
        $this->assertSame([$money['id'], 'money'], [$locked['id'], $locked['type']]);
    }
}
