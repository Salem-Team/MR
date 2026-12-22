<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CrmOption;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientLeadStageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        // مراحل الترحيل تُزرع بلا مستأجر في بيئة الاختبار؛ نربطها بالمستأجر الافتراضي كما في الإنتاج
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', [...$slugs, 'leads.view'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');

        return $user;
    }

    private function client(array $attrs = []): Client
    {
        return Client::create($attrs + ['tenant_id' => auth()->user()?->tenant_id, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function stage(string $key): LeadStatus
    {
        return LeadStatus::withoutGlobalScopes()->where('key', $key)->firstOrFail();
    }

    #[Test]
    public function priority_and_source_are_editable_one_at_a_time(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        [$priority, $source] = [CrmOption::names('priority')[0], CrmOption::names('lead_source')[0]];
        $client = $this->client();
        $url = "/leads/{$client->id}/classification";

        $this->patch($url, ['priority' => $priority])->assertSessionHasNoErrors();
        $this->patch($url, ['source' => $source])->assertSessionHasNoErrors();
        $this->assertSame([$priority, $source], [$client->fresh()->priority, $client->fresh()->source]);

        $this->patch($url, ['priority' => 'غير موجود'])->assertSessionHasErrors('priority');
        $this->patch($url, ['priority' => null])->assertSessionHasNoErrors();
        $this->assertSame([null, $source], [$client->fresh()->priority, $client->fresh()->source]);
    }

    #[Test]
    public function done_stage_wins_open_deal_or_creates_one(): void
    {
        $this->userWith([]);
        $done = $this->stage('done')->id;

        $fresh = $this->client();
        $fresh->update(['lead_status_id' => $done]);
        $this->assertSame(['won'], $fresh->deals()->pluck('stage')->all());

        $withOpen = $this->client();
        $withOpen->deals()->create(['tenant_id' => $withOpen->tenant_id, 'title' => 'x', 'stage' => 'proposal', 'currency' => 'EGP']);
        $withOpen->update(['lead_status_id' => $done]);
        $this->assertSame(['won'], $withOpen->deals()->pluck('stage')->all());
    }

    #[Test]
    public function default_stages_exist_with_single_default(): void
    {
        $all = LeadStatus::withoutGlobalScopes()->orderBy('sort_order')->pluck('name', 'key')->all();
        $this->assertCount(5, $all);
        // أسماء المراحل الموجودة قبل التوسعة تبقى كما هي
        $this->assertSame(['صفقة مكتملة', 'خسارة', 'لم يرد'], [$all['done'], $all['lost'], $all['no_answer']]);
        $this->assertSame('new', LeadStatus::withoutGlobalScopes()->where('is_default', true)->sole()->key);
    }

    #[Test]
    public function pipeline_client_gets_default_status_and_plain_client_gets_none(): void
    {
        $this->userWith(['clients.view', 'clients.create']);
        $base = ['name' => 'عميل', 'email' => 'a@example.com', 'status' => 'prospect', 'phone' => '+201000000020', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'];

        $this->post(route('clients.store'), $base + ['pipeline' => true], $this->headers())->assertRedirect();
        $this->assertSame($this->stage('new')->id, Client::where('email', 'a@example.com')->value('lead_status_id'));

        $this->post(route('clients.store'), ['email' => 'b@example.com'] + $base, $this->headers())->assertRedirect();
        $this->assertNull(Client::where('email', 'b@example.com')->value('lead_status_id'));
    }

    #[Test]
    public function changing_status_is_audited_and_validated(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $url = route('clients.lead-status', $client);

        $this->patch($url, ['lead_status_id' => $this->stage('done')->id], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->stage('done')->id, $client->fresh()->lead_status_id);
        $this->assertSame(1, AuditLog::where('action', 'lead_status_changed')->where('model_id', $client->id)->count());

        $inactive = LeadStatus::factory()->create(['is_active' => false]);
        $this->patch($url, ['lead_status_id' => $inactive->id], $this->headers())->assertStatus(422)->assertJsonValidationErrors('lead_status_id');
        $this->patch($url, ['lead_status_id' => 999999], $this->headers())->assertStatus(422)->assertJsonValidationErrors('lead_status_id');
        $this->assertSame($this->stage('done')->id, $client->fresh()->lead_status_id);
    }

    #[Test]
    public function patch_lead_status_requires_clients_edit(): void
    {
        $this->userWith(['clients.view']);
        $client = $this->client();
        $this->patch(route('clients.lead-status', $client), ['lead_status_id' => $this->stage('done')->id], $this->headers())->assertStatus(403);
    }

    #[Test]
    public function qualify_keeps_status_and_is_audited(): void
    {
        $user = $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client(['lead_status_id' => $this->stage('lost')->id]);

        $this->post(route('clients.qualify', $client), [], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $client->refresh();
        $this->assertTrue($client->is_qualified);
        $this->assertSame($user->id, $client->qualified_by);
        $this->assertSame($this->stage('lost')->id, $client->lead_status_id);
        $this->assertSame(1, AuditLog::where('action', 'qualified')->where('model_id', $client->id)->count());
    }

    #[Test]
    public function unqualify_clears_qualification_and_requires_edit(): void
    {
        $user = $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $client->qualify($user->id);

        $this->delete(route('clients.unqualify', $client), [], $this->headers())->assertSessionHasNoErrors();
        $client->refresh();
        $this->assertFalse($client->is_qualified);
        $this->assertNull($client->qualified_by);

        $client->qualify($user->id);
        $this->userWith(['clients.view']);
        $this->delete(route('clients.unqualify', $client), [], $this->headers())->assertStatus(403);
        $this->assertTrue($client->refresh()->is_qualified);
    }

    #[Test]
    public function index_filters_qualified_only(): void
    {
        $this->userWith(['clients.view']);
        $this->client()->qualify();
        $this->client();

        $this->get(route('clients.index', ['qualified' => 1, 'potential' => 'all']), $this->headers())->assertJsonPath('props.clients.total', 1);
    }

    #[Test]
    public function stage_crud_requires_manage_permission(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        $payload = ['key' => 'x1', 'name' => 'س', 'sort_order' => 9, 'is_default' => false, 'is_active' => true];
        $this->post(route('clients.lead-statuses.store'), $payload, $this->headers())->assertStatus(403);
        $this->put(route('clients.lead-statuses.update', $this->stage('lost')), array_diff_key($payload, ['key' => 1]), $this->headers())->assertStatus(403);
        $this->delete(route('clients.lead-statuses.destroy', $this->stage('lost')), [], $this->headers())->assertStatus(403);
    }

    #[Test]
    public function manager_can_add_stage_and_only_one_default_remains(): void
    {
        $this->userWith(['clients.view', 'clients.manage_lead_statuses']);
        $payload = ['key' => 'hot', 'name' => 'ساخن', 'name_en' => 'Hot', 'color' => '#0284C7', 'probability' => 20, 'expected_days' => 3, 'sort_order' => 9, 'is_default' => true, 'is_active' => true];
        $this->post(route('clients.lead-statuses.store'), $payload, $this->headers())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('hot', LeadStatus::withoutGlobalScopes()->where('is_default', true)->sole()->key);

        // لا يمكن إلغاء الافتراضية مباشرة
        $hot = $this->stage('hot');
        $this->put(route('clients.lead-statuses.update', $hot), ['is_default' => false] + array_diff_key($payload, ['key' => 1]), $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors('is_default');
    }

    #[Test]
    public function cannot_delete_stage_in_use(): void
    {
        $this->userWith(['clients.view', 'clients.manage_lead_statuses']);
        $lost = $this->stage('lost');
        $this->client(['lead_status_id' => $lost->id]);

        $this->delete(route('clients.lead-statuses.destroy', $lost), [], $this->headers())->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertNotNull(LeadStatus::withoutGlobalScopes()->find($lost->id));

        $this->delete(route('clients.lead-statuses.destroy', $this->stage('no_answer')), [], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(LeadStatus::withoutGlobalScopes()->where('key', 'no_answer')->first());
    }
}
