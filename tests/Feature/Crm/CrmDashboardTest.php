<?php

namespace Tests\Feature\Crm;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function dashboard_renders_for_deals_viewer_and_is_forbidden_otherwise(): void
    {
        $tenantId = (int) Tenant::query()->value('id');
        $mk = function (array $slugs) use ($tenantId) {
            $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'tenant_id' => $tenantId]);
            $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
            $u = User::factory()->create(['tenant_id' => $tenantId]);
            $u->roles()->attach($role->id);

            return $u;
        };
        $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $branch = \App\Models\Branch::create(['tenant_id' => $tenantId, 'name' => 'فرع اختبار', 'code' => 'T'.uniqid(), 'is_active' => true]);
        $client = \App\Models\Client::create(['tenant_id' => $tenantId, 'branch_id' => $branch->id, 'name' => 'عميل', 'email' => uniqid().'@x.com', 'status' => 'active']);
        foreach (['won' => 500, 'lost' => 100, 'proposal' => 200] as $stage => $value) {
            \App\Models\Deal::create(['tenant_id' => $tenantId, 'client_id' => $client->id, 'title' => $stage, 'value' => $value, 'currency' => 'EGP', 'stage' => $stage, 'expected_close_date' => today()->addDays(3)]);
        }

        $this->actingAs($mk(['crm.deals.view']))->get('/crm/dashboard', $h)
            ->assertOk()->assertJsonPath('props.deals.win_rate', 50)->assertJsonPath('props.deals.won_value', 500)
            ->assertJsonPath('props.branches.0.deals', 3)
->assertJsonPath('component', 'Crm/Dashboard')
            ->assertJsonStructure(['props' => ['deals', 'clients', 'stages', 'branches', 'trend']]);

        $this->get('/crm/dashboard?branch_id=999999&grain=week', $h)
            ->assertJsonPath('props.deals.open_count', 0)->assertJsonPath('props.filters.grain', 'week')
            ->assertJsonCount(12, 'props.trend.labels')->assertJsonPath('props.clients.total', 0);
        $this->get('/crm/dashboard?grain=day&created=today', $h)
            ->assertJsonCount(30, 'props.trend.labels')->assertJsonPath('props.trend.clients.29', 1)
            ->assertJsonPath('props.bySource.0.cnt', 1)->assertJsonPath('props.filters.created', 'today');

        // المتابعة المتأخرة تستثني العملاء المنتهين، مثل قائمة العملاء
        $lost = \App\Models\LeadStatus::query()->firstOrCreate(['tenant_id' => $tenantId, 'key' => 'lost'], ['name' => 'خسارة']);
        $client->update(['follow_up_at' => now()->subDay()]);
        \App\Models\Client::create(['tenant_id' => $tenantId, 'branch_id' => $branch->id, 'name' => 'خاسر', 'email' => uniqid().'@x.com', 'status' => 'active', 'lead_status_id' => $lost->id, 'follow_up_at' => now()->subDay()]);
        $this->actingAs($mk(['crm.deals.view']))->get('/crm/dashboard', $h)->assertJsonPath('props.clients.follow_up_due', 1);

        // آخر المستندات: معها اسم العميل، ولا تظهر بدون صلاحية عرض العملاء
        \App\Models\ClientDocument::create(['tenant_id' => $tenantId, 'client_id' => $client->id, 'name' => 'مخطط', 'filename' => 'p.pdf', 'original_filename' => 'p.pdf', 'file_path' => 'client-documents/p.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf', 'file_type' => '2d', 'uploaded_by' => User::factory()->create(['tenant_id' => $tenantId])->id]);
        $this->get('/crm/dashboard', $h)->assertJsonCount(0, 'props.latestDocuments');
        $this->actingAs($mk(['crm.deals.view', 'clients.view']))->get('/crm/dashboard', $h)
            ->assertJsonPath('props.latestDocuments.0.name', 'مخطط')->assertJsonPath('props.latestDocuments.0.client', 'عميل');

        // العقود: لا تظهر دون صلاحيتها، وعقود 3D تحتاج صلاحية عروض السعر
        \App\Models\Contract::create(['tenant_id' => $tenantId, 'client_id' => $client->id, 'contract_number' => 'CON-T', 'subject' => 'عقد', 'value' => 900, 'currency' => 'EGP', 'status' => 'draft', 'execution_type' => 'cost_plus', 'start_date' => today()]);
        $this->actingAs($mk(['crm.deals.view']))->get('/crm/dashboard', $h)->assertJsonPath('props.contracts', null);
        $this->actingAs($mk(['crm.deals.view', 'work.contracts.view']))->get('/crm/dashboard', $h)
            ->assertJsonCount(2, 'props.contracts.kinds')->assertJsonPath('props.contracts.kinds.1.count', 1)
            ->assertJsonPath('props.contracts.kinds.1.value', 900)->assertJsonPath('props.contracts.latest.0.number', 'CON-T');
        $this->actingAs($mk(['crm.deals.view', 'work.contracts.view', 'finance.price_quotes.view']))->get('/crm/dashboard', $h)
            ->assertJsonPath('props.contracts.kinds.0.key', '3d');

        $this->actingAs($mk([]))->get('/crm/dashboard', $h)->assertForbidden();
    }
}
