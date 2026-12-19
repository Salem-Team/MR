<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmAutoAssignment;
use App\Models\CrmOption;
use App\Models\CrmTeam;
use App\Models\LeadPipeline;
use App\Models\LeadStatus;
use App\Models\LeadSubStatus;
use App\Models\ModuleSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmSettingsTest extends TestCase
{
    private const BASE = '/system/settings';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function user(array $slugs = []): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', [...$slugs, 'clients.potential.view'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function actingWith(array $slugs): User
    {
        $user = $this->user($slugs);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function client(array $attrs = []): Client
    {
        return Client::create($attrs + ['tenant_id' => auth()->user()?->tenant_id, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function stage(string $key): LeadStatus
    {
        return LeadStatus::query()->where('key', $key)->firstOrFail();
    }

    #[Test]
    public function migration_seeds_default_pipeline_and_stages(): void
    {
        $this->actingWith([]);
        $pipeline = LeadPipeline::query()->where('is_default', true)->sole();
        $this->assertSame('مبيعات', $pipeline->name);
        $this->assertSame(5, $pipeline->stages()->count());
        $this->assertSame(['new', 'follow_up', 'no_answer', 'done', 'lost'], LeadStatus::ordered()->pluck('key')->all());
        $this->assertSame(100, $this->stage('done')->probability);
        // الاسم الذي كان موجودًا يبقى
        $this->assertSame('خسارة', $this->stage('lost')->name);
    }

    #[Test]
    public function stages_pipelines_and_sub_statuses_crud(): void
    {
        $this->actingWith(['clients.view']);
        $this->get(self::BASE.'/crm-stages', $this->headers())->assertStatus(403);

        $this->actingWith(['clients.view', 'clients.manage_lead_statuses']);
        $this->get(self::BASE.'/crm-stages', $this->headers())->assertOk()->assertJsonPath('component', 'SystemSettings/CrmStages');

        $this->post(self::BASE.'/crm-stages/pipelines', ['name' => 'ما بعد البيع'], $this->headers())->assertRedirect();
        $pipeline = LeadPipeline::query()->where('name', 'ما بعد البيع')->firstOrFail();

        $payload = ['name' => 'مرحلة جديدة', 'name_en' => 'New stage', 'color' => '#0284C7', 'sort_order' => 1, 'is_default' => false, 'is_active' => true,
            'probability' => 30, 'expected_days' => 4, 'pipeline_id' => $pipeline->id];
        $this->post('/leads/lead-statuses', ['name_en' => '', 'color' => 'blue'] + $payload, $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors(['name_en', 'color']);
        $this->post('/leads/lead-statuses', $payload, $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $stage = LeadStatus::query()->where('name', 'مرحلة جديدة')->firstOrFail();
        $this->assertNotEmpty($stage->key);
        $this->assertSame([30, 4, $pipeline->id], [$stage->probability, $stage->expected_days, $stage->pipeline_id]);
        $this->assertSame('مرحلة جديدة (ما بعد البيع)', LeadStatus::ordered()->last()->label);

        $this->delete(self::BASE."/crm-stages/pipelines/{$pipeline->id}", [], $this->headers())->assertStatus(422);
        $default = LeadPipeline::query()->where('is_default', true)->sole();
        $this->delete(self::BASE."/crm-stages/pipelines/{$default->id}", [], $this->headers())->assertStatus(422);

        $this->post(self::BASE."/crm-stages/{$stage->id}/sub-statuses", ['name' => 'ينتظر'], $this->headers())->assertRedirect();
        $sub = LeadSubStatus::query()->sole();
        $client = $this->client(['lead_status_id' => $stage->id, 'lead_sub_status_id' => $sub->id]);
        $this->delete(self::BASE."/crm-stages/sub-statuses/{$sub->id}", [], $this->headers())->assertStatus(422);

        // الانتقال لمرحلة أخرى يزيل الحالة الفرعية
        $client->update(['lead_status_id' => $this->stage('follow_up')->id]);
        $this->assertNull($client->fresh()->lead_sub_status_id);
        $this->delete(self::BASE."/crm-stages/sub-statuses/{$sub->id}", [], $this->headers())->assertRedirect();

        $this->post(self::BASE.'/crm-stages/reorder', ['ids' => [$this->stage('lost')->id, $this->stage('done')->id]], $this->headers())->assertRedirect();
        $this->assertSame([1, 2], [$this->stage('lost')->sort_order, $this->stage('done')->sort_order]);

        $this->delete('/leads/lead-statuses/'.$this->stage('done')->id, [], $this->headers())->assertStatus(422);
        $this->delete("/leads/lead-statuses/{$stage->id}", [], $this->headers())->assertRedirect();
        $this->delete(self::BASE."/crm-stages/pipelines/{$pipeline->id}", [], $this->headers())->assertRedirect();
        $this->assertSame(1, LeadPipeline::query()->count());
    }

    #[Test]
    public function sub_status_must_belong_to_the_chosen_stage(): void
    {
        $this->actingWith(['clients.view', 'clients.create', 'clients.edit']);
        $sub = LeadSubStatus::create(['lead_status_id' => $this->stage('no_answer')->id, 'name' => 'ساخن']);

        $this->post(route('clients.store'), ['name' => 'ع', 'email' => 'x@example.com', 'status' => 'prospect',
            'lead_status_id' => $this->stage('follow_up')->id, 'lead_sub_status_id' => $sub->id], $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors('lead_sub_status_id');

        $client = $this->client(['lead_status_id' => $this->stage('no_answer')->id]);
        $this->post(route('clients.activities.store', $client), ['type' => 'مكالمة', 'note' => 'ن', 'lead_sub_status_id' => $sub->id], $this->headers())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($sub->id, $client->fresh()->lead_sub_status_id);
    }

    #[Test]
    public function movement_rules_are_enforced(): void
    {
        $this->actingWith(['clients.view', 'clients.edit']);
        $followUp = $this->stage('follow_up')->id;
        $lost = $this->client(['lead_status_id' => $this->stage('lost')->id]);
        $done = $this->client(['lead_status_id' => $this->stage('done')->id]);

        $this->patch(route('clients.lead-status', $done), ['lead_status_id' => $followUp], $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors('lead_status_id');
        $this->post(route('clients.activities.store', $done), ['type' => 'مكالمة', 'note' => 'ن', 'lead_status_id' => $followUp], $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors('lead_status_id');
        $this->assertSame($this->stage('done')->id, $done->fresh()->lead_status_id);
        // النشاط لا يُسجل عند رفض الانتقال
        $this->assertSame(0, $done->activities()->where('action', 'مكالمة')->count());

        $this->patch(route('clients.lead-status', $lost), ['lead_status_id' => $followUp], $this->headers())->assertSessionHasNoErrors();

        ModuleSetting::set('crm.allow_reopen_lost', false);
        ModuleSetting::set('crm.allow_leave_done', true);
        $lost->fresh()->update(['lead_status_id' => $this->stage('lost')->id]);
        $this->patch(route('clients.lead-status', $lost), ['lead_status_id' => $followUp], $this->headers())->assertStatus(422);
        $this->patch(route('clients.lead-status', $done), ['lead_status_id' => $followUp], $this->headers())->assertSessionHasNoErrors();
    }

    #[Test]
    public function restore_defaults_adds_missing_options_and_deletes_nothing(): void
    {
        $this->actingWith(['settings.system.view', 'settings.system.edit']);
        CrmOption::query()->where('type', 'loss_reason')->where('name', 'مكرر')->delete();
        CrmOption::create(['type' => 'loss_reason', 'name' => 'سببي', 'sort_order' => 99, 'is_active' => true]);

        $this->post(self::BASE.'/crm-options/loss_reason/restore-defaults', [], $this->headers())->assertRedirect();

        $names = CrmOption::query()->where('type', 'loss_reason')->pluck('name');
        $this->assertContains('مكرر', $names);
        $this->assertContains('سببي', $names);
        $this->assertSame($names->count(), $names->unique()->count());
        $this->assertEmpty(array_diff(CrmOption::DEFAULTS['loss_reason'], $names->all()));
    }

    #[Test]
    public function activity_type_comes_from_the_option_list(): void
    {
        $this->actingWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $url = route('clients.activities.store', $client);

        $this->post($url, ['type' => 'معاينة', 'note' => 'ن'], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        CrmOption::query()->where('type', 'activity_type')->where('name', 'معاينة')->update(['is_active' => false]);
        $this->post($url, ['type' => 'معاينة', 'note' => 'ن'], $this->headers())->assertStatus(422)->assertJsonValidationErrors('type');
        $this->post($url, ['type' => 'call', 'note' => 'ن'], $this->headers())->assertStatus(422)->assertJsonValidationErrors('type');
    }

    #[Test]
    public function teams_crud(): void
    {
        $member = $this->user();
        $this->actingWith(['settings.system.view']);
        $payload = ['name' => 'فريق أ', 'leader_id' => $member->id, 'is_active' => true, 'member_ids' => [$member->id]];
        $this->post(self::BASE.'/crm-teams', $payload, $this->headers())->assertStatus(403);

        $this->actingWith(['settings.system.view', 'settings.system.edit']);
        $this->post(self::BASE.'/crm-teams', $payload, $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $team = CrmTeam::query()->sole();
        $this->assertSame([$member->id], $team->members()->pluck('users.id')->all());
        $this->get(self::BASE.'/crm-teams', $this->headers())->assertOk()->assertJsonPath('component', 'SystemSettings/CrmTeams');

        $this->put(self::BASE."/crm-teams/{$team->id}", ['name' => 'فريق ب', 'member_ids' => []] + $payload, $this->headers())->assertRedirect();
        $this->assertSame('فريق ب', $team->fresh()->name);
        $this->assertSame(0, $team->members()->count());

        $this->delete(self::BASE."/crm-teams/{$team->id}", [], $this->headers())->assertRedirect();
        $this->assertSame(0, CrmTeam::query()->count());
    }

    #[Test]
    public function new_clients_are_assigned_round_robin_only_when_enabled(): void
    {
        $a = $this->user();
        $b = $this->user();
        $inactive = $this->user();
        $inactive->forceFill(['status' => 'inactive'])->save();
        $c = $this->user();
        $this->actingWith(['settings.system.view', 'settings.system.edit']);
        $this->assertNull($this->client()->assigned_to);

        $team = CrmTeam::create(['name' => 'ف', 'is_active' => true]);
        $team->members()->sync([$a->id, $inactive->id]);
        $settings = ['enabled' => true, 'team_ids' => [$team->id], 'user_ids' => [$b->id]];
        $this->put(self::BASE.'/crm-assignment', $settings, $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->get(self::BASE.'/crm-assignment', $this->headers())->assertOk()->assertJsonPath('props.settings.enabled', true);

        $assigned = [$this->client()->assigned_to, $this->client()->assigned_to, $this->client()->assigned_to];
        $this->assertSame([$a->id, $b->id, $a->id], $assigned);
        $this->assertSame($c->id, $this->client(['assigned_to' => $c->id])->assigned_to);

        // الفريق المحذوف لا يظهر في الإعدادات
        $team->delete();
        $this->get(self::BASE.'/crm-assignment', $this->headers())->assertJsonPath('props.settings.team_ids', []);

        //مجموعة فارغة = كل الموظفين النشطين
        CrmAutoAssignment::query()->sole()->update(['team_ids' => [], 'user_ids' => []]);
        $pool = CrmAutoAssignment::query()->sole()->pool();
        $this->assertContains($c->id, $pool);
        $this->assertNotContains($inactive->id, $pool);
    }
}
