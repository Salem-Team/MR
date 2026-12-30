<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientDocument;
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

class ClientJourneyEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles(Role::where('slug', $role)->pluck('id')->all());
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function end_button_closes_journey_at_open_stage_only_with_permission(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل', 'phone' => '01000000008']);
        $service = app(ClientWorkflowService::class);
        $service->enter($client, '2d', null, $admin);
        $url = route('clients.workflow.end', $client);

        $this->actingAs($this->user('moderator'))->post($url, ['stage' => 'meeting'])->assertForbidden();
        $this->actingAs($admin)->post($url, ['stage' => 'design2d'])->assertSessionHasErrors('stage');
        $this->post($url, ['stage' => 'meeting', 'reason' => 'اكتفى بالتصميم'])->assertSessionHasNoErrors();

        $this->assertSame('done', ClientWorkflowService::currentStage($client->assignments()->get()));
        $this->assertDatabaseHas('client_activities', ['client_id' => $client->id, 'action' => 'workflow_closed']);
        $service->rewind($client, 'design2d', $admin);
        $this->assertSame('design2d', $client->assignments()->whereNull('completed_at')->value('stage'));
    }

    #[Test]
    public function journey_can_end_after_2d_by_removing_the_rest_for_this_client(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل', 'phone' => '01000000009']);
        $service = app(ClientWorkflowService::class);
        $service->enter($client, '2d', null, $admin);
        $service->rewind($client, 'design2d', $admin);
        WorkflowStage::materialize($admin->tenant_id);
        ClientDocument::create(['tenant_id' => $admin->tenant_id, 'client_id' => $client->id, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => '2d', 'uploaded_by' => $admin->id, 'version' => 1, 'review_status' => 'approved']);

        $order = array_keys(WorkflowStage::forClient($client));
        $this->assertSame('shop_drawing', $order[array_search('design3d', $order, true) + 1]);
        foreach (array_slice($order, array_search('design2d', $order, true) + 1) as $key) {
            $this->delete(route('clients.workflow.stages.destroy', [$client, $key]))->assertSessionHasNoErrors();
        }

        $service->complete($client->fresh(), $admin, 'design2d');
        $this->assertSame('done', ClientWorkflowService::currentStage($client->assignments()->get()));
    }

    #[Test]
    public function new_client_starts_at_the_chosen_stage_only_for_those_allowed(): void
    {
        $required = ['unit_type' => 'شقة', 'unit_location' => 'الرياض', 'unit_finishing' => 'على الطوب', 'unit_area' => '120', 'status' => 'prospect'];
        $this->actingAs($this->user('admin'))->post('/leads', $required + [
            'name' => 'معاه الاتنين', 'phone' => '01000000001', 'journey_entry' => '2d3d', 'journey_cost_type' => 'cost_plus',
        ])->assertSessionHasNoErrors();
        $client = Client::where('phone', '01000000001')->firstOrFail();

        $this->assertSame(['materials'], $client->assignments()->pluck('stage')->all());
        $this->assertSame('cost_plus', app(ClientWorkflowService::class)->meetingMeta($client)['cost_type']);

        // مودريتور بلا صلاحية إعادة التعيين: الاختيار يُتجاهل
        $this->actingAs($this->user('moderator'))->post('/leads', $required + [
            'name' => 'عادي', 'phone' => '01000000002', 'journey_entry' => '2d',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['data'], Client::where('phone', '01000000002')->firstOrFail()->assignments()->pluck('stage')->all());
    }

    #[Test]
    public function existing_client_moves_forward_without_marking_skipped_stages_done(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل', 'phone' => '01000000003']);
        $service = app(ClientWorkflowService::class);

        $service->enter($client, '2d', null, $admin);

        $this->assertSame(['meeting'], $client->assignments()->pluck('stage')->all());
        $this->assertSame(['data', 'booking', 'visit', 'design2d'], $service->passedByEntry($client));
        $this->assertDatabaseHas('client_activities', ['client_id' => $client->id, 'description' => 'بداية الرحلة: معاه تصميم 2D سليم']);

        // الرجوع لمرحلة سابقة للبداية يعمل، والمراحل قبلها تبقى منجزة
        $service->rewind($client, 'design2d', $admin);
        $this->assertSame('design2d', $client->assignments()->whereNull('completed_at')->value('stage'));
        $this->assertSame(['data', 'booking', 'visit', 'design2d'], $service->passedByEntry($client));

        $service->enter($client, '2d', null, $admin);
        $this->expectException(ValidationException::class);
        $service->enter($client, 'visit', null, $admin); // رجوع: بزر الإرجاع لا من هنا
    }
}
