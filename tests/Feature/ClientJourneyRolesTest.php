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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientJourneyRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $column, array $roles = []): User
    {
        $user = User::factory()->create(['role' => $column, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles(Role::whereIn('slug', $roles ?: [$column])->pluck('id')->all());
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function role_added_from_roles_page_gets_the_stage_and_is_money_blind(): void
    {
        $designer = $this->user('employee', ['employee', 'designer_3d']);
        $client = Client::create(['tenant_id' => $designer->tenant_id, 'name' => 'عميل', 'phone' => '01000000000']);

        $this->assertSame($designer->id, app(ClientWorkflowService::class)->assignee('design3d', $client)?->id);
        $this->assertTrue($designer->isMoneyBlind());
        $this->assertFalse($this->user('employee', ['employee', 'designer_3d', 'accountant'])->isMoneyBlind());
    }

    #[Test]
    public function design2d_goes_to_the_2d_designer_when_one_exists(): void
    {
        $designer = $this->user('designer_2d');
        $client = Client::create(['tenant_id' => $designer->tenant_id, 'name' => 'عميل', 'phone' => '01000000009']);

        $this->assertSame($designer->id, app(ClientWorkflowService::class)->assignee('design2d', $client)?->id);
    }

    #[Test]
    public function the_moderator_who_enters_the_lead_holds_the_data_stage(): void
    {
        $this->user('moderator');
        $entering = $this->user('moderator');
        $sales = $this->user('sales');
        $this->actingAs($entering);

        $client = Client::create(['tenant_id' => $entering->tenant_id, 'name' => 'عميل', 'phone' => '01000000002', 'assigned_to' => $sales->id]);

        $this->assertSame($entering->id, $client->currentAssignment->user_id);
        $this->assertSame($sales->id, (int) $client->fresh()->assigned_to);
    }

    #[Test]
    public function chosen_sales_owner_books_and_stays_owner_through_later_stages(): void
    {
        $admin = $this->user('admin');
        $moderator = $this->user('moderator');
        $this->user('sales');
        $chosen = $this->user('sales');
        $svc = app(ClientWorkflowService::class);

        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل', 'phone' => '01000000001', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'assigned_to' => $chosen->id]);
        $this->assertSame($moderator->id, $client->currentAssignment->user_id);
        $client->forceFill(['is_qualified' => true])->save();

        $booking = $svc->complete($client, $admin, 'data');
        $this->assertSame($chosen->id, $booking->user_id);
        $booking->update(['meta' => ['visit_at' => 'x']]);
        $svc->complete($client, $admin, 'booking');

        $this->assertSame($chosen->id, (int) $client->fresh()->assigned_to);
    }

    #[Test]
    public function only_sales_role_holders_are_flagged_for_sales_owner(): void
    {
        $sales = $this->user('sales');
        $moderator = $this->user('moderator');

        $flags = User::flagSales(User::query()->get())->pluck('is_sales', 'id');

        $this->assertTrue($flags[$sales->id]);
        $this->assertFalse($flags[$moderator->id]);
    }
}
