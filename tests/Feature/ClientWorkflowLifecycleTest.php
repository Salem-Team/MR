<?php

namespace Tests\Feature;

use App\Imports\ClientsImport;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Services\WebsiteLeadService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientWorkflowLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function moderator(): User
    {
        $u = User::factory()->create(['role' => 'moderator', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $u->syncRoles([Role::where('slug', 'moderator')->value('id')]);

        return $u;
    }

    private function client(array $attrs = []): Client
    {
        return Client::create($attrs + ['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function lostId(): int
    {
        return LeadStatus::withoutGlobalScopes()->where('key', 'lost')->value('id');
    }

    #[Test]
    public function manual_client_starts_at_data_with_moderator(): void
    {
        $busy = $this->moderator();
        $free = $this->moderator();
        ClientAssignment::create(['tenant_id' => $busy->tenant_id, 'client_id' => $this->client()->id, 'stage' => 'data', 'user_id' => $busy->id, 'assigned_at' => now()]);

        $c = $this->client();

        $open = ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->get();
        $this->assertCount(1, $open);
        $this->assertSame('data', $open[0]->stage);
        $this->assertSame($free->id, $open[0]->user_id);
        $this->assertSame($free->id, $c->fresh()->assigned_to);
    }

    #[Test]
    public function website_lead_starts_journey(): void
    {
        $mod = $this->moderator();
        auth()->logout();
        WebsiteLeadService::capture('زائر', '01012345678', 'رسالة', null);

        $c = Client::withoutGlobalScopes()->where('source', 'الموقع الإلكتروني')->firstOrFail();
        $this->assertSame('data', ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->value('stage'));
        $this->assertSame($mod->id, $c->assigned_to);
    }

    #[Test]
    public function import_does_not_start_journey(): void
    {
        $user = $this->moderator();
        $this->actingAs($user, 'web');
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($path, "الاسم,الهاتف\nمستورد,01099999999\n");
        (new ClientsImport($user))->import($path);

        $c = Client::where('name', 'مستورد')->firstOrFail();
        $this->assertSame($user->id, $c->assigned_to);
        $this->assertSame(0, ClientAssignment::where('client_id', $c->id)->count());

        // العميل الذي لم يبدأ لا يتأثر بالاستيراد التالي: الإنشاء اليدوي بعده يبدأ عادي
        $this->assertSame(1, ClientAssignment::where('client_id', $this->client()->id)->count());
    }

    #[Test]
    public function lost_closes_open_stage_and_logs_reason_with_user(): void
    {
        $mod = $this->moderator();
        $this->actingAs($mod, 'web');
        $c = $this->client();

        $c->update(['lead_status_id' => $this->lostId(), 'loss_reason' => 'السعر مرتفع']);

        $this->assertSame(0, ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->count());
        $logs = ClientActivity::where('client_id', $c->id)->where('description', 'like', '%السعر مرتفع%')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($mod->id, $logs[0]->user_id);
        $this->assertSame('workflow_closed', $logs[0]->action);
    }

    #[Test]
    public function lost_without_open_stage_is_fine(): void
    {
        $mod = $this->moderator();
        $this->actingAs($mod, 'web');
        $c = $this->client();
        ClientAssignment::where('client_id', $c->id)->delete();

        $c->update(['lead_status_id' => $this->lostId(), 'loss_reason' => 'غير جاد']);

        $logs = ClientActivity::where('client_id', $c->id)->where('description', 'like', '%غير جاد%')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($mod->id, $logs[0]->user_id);
    }

    #[Test]
    public function failing_start_does_not_abort_client_creation(): void
    {
        $this->app->bind(\App\Services\ClientWorkflowService::class, fn () => new class extends \App\Services\ClientWorkflowService {
            public function start(Client $c, ?int $holderId = null, ?string $entry = null, ?string $costType = null): ClientAssignment
            {
                throw new \RuntimeException('boom');
            }
        });

        $c = $this->client(['name' => 'باقٍ']);

        $this->assertTrue(Client::where('name', 'باقٍ')->whereKey($c->id)->exists());
    }
}
