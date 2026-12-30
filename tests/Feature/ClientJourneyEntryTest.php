<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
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
