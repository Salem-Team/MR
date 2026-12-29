<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientWorkflowHttpTest extends TestCase
{
    use \Tests\Concerns\MakesDepartmentManager;

    protected function setUp(): void
    {
        parent::setUp();
        // هذه الاختبارات تتحكم في بدء الرحلة بنفسها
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

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function open(Client $c, string $stage, ?User $holder): ClientAssignment
    {
        $c->forceFill(['assigned_to' => $holder?->id])->saveQuietly();

        return ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now()]);
    }

    private function openStages(Client $c): array
    {
        return ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->pluck('stage')->all();
    }

    private function complete(Client $c, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('clients.workflow.complete', $c), $data, $this->headers());
    }

    private function manager(string $department): User
    {
        return $this->makeManager($this->user('employee'), $department);
    }

    private function holderOf(Client $c, string $stage): ?int
    {
        return ClientAssignment::where('client_id', $c->id)->where('stage', $stage)->whereNull('completed_at')->value('user_id');
    }

    #[Test]
    public function department_stage_goes_to_the_manager_and_finisher_gets_no_employee_names(): void
    {
        $sales = $this->user('sales');
        $engineer = $this->user('site_engineer');
        $boss = $this->manager('technical_office');
        $c = $this->client();
        $this->open($c, 'booking', $sales);

        $this->actingAs($sales, 'web');
        $props = $this->get(route('clients.show', $c), $this->headers())->json('props');
        $this->assertSame(['label', 'department', 'receiver'], array_keys($props['workflow']['next_stage']));
        $this->assertSame('المكتب الفني', $props['workflow']['next_stage']['department']);
        $this->assertSame('مدير المكتب الفني', $props['workflow']['next_stage']['receiver']);
        $this->assertNull($props['workflow']['assign_candidates']);

        $this->complete($c, ['stage' => 'booking', 'visit_at' => '2027-02-01 10:00', 'next_user_id' => $engineer->id])->assertRedirect()->assertSessionHas('success', 'تم إنهاء المرحلة وإسناد «معاينة» إلى المكتب الفني');
        $this->assertSame('الأدمن (لم يُحدَّد مدير لقسم الحسابات)', app(\App\Services\ClientWorkflowService::class)->handover($c, 'price3d')['receiver']);
        $this->assertSame($boss->id, $this->holderOf($c, 'visit'));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $boss->id]);
    }

    #[Test]
    public function department_manager_assigns_own_department_employees_only(): void
    {
        $engineer = $this->user('site_engineer');
        $accountant = $this->user('accountant');
        $boss = $this->manager('technical_office');
        $c = $this->client();
        $this->open($c, 'visit', $boss);

        $this->actingAs($boss, 'web');
        $ids = array_column($this->get(route('clients.show', $c), $this->headers())->json('props.workflow.assign_candidates'), 'id');
        $this->assertEqualsCanonicalizing([$engineer->id, $boss->id], $ids);

        $reassign = fn (Client $client, User $to) => $this->postJson(route('clients.workflow.reassign', $client), ['user_id' => $to->id], $this->headers());
        $reassign($c, $accountant)->assertJsonValidationErrors('to');
        $reassign($c, $engineer)->assertRedirect();
        $this->assertSame($engineer->id, $this->holderOf($c, 'visit'));

        $money = $this->client();
        $this->open($money, 'price3d', $accountant);
        $reassign($money, $engineer)->assertForbidden();
        $this->assertSame($accountant->id, $this->holderOf($money, 'price3d'));
    }

    #[Test]
    public function department_stage_without_a_manager_goes_to_the_admin(): void
    {
        $sales = $this->user('sales');
        $this->user('site_engineer');
        $admin = $this->user('admin');
        $c = $this->client();
        $this->open($c, 'booking', $sales);

        $this->actingAs($sales, 'web');
        $this->complete($c, ['stage' => 'booking', 'visit_at' => '2027-02-01 10:00'])->assertRedirect();

        $this->assertSame($admin->id, $this->holderOf($c, 'visit'));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
    }

    #[Test]
    public function custom_stage_takes_its_department_from_settings(): void
    {
        $boss = $this->manager('accounts');
        $c = $this->client();
        $this->open($c, 'data', null);

        $this->actingAs($this->user('admin'), 'web');
        $this->postJson(route('clients.workflow.stages.store', $c), ['name' => 'مراجعة', 'role' => 'sales', 'department' => 'x'], $this->headers())->assertJsonValidationErrors('department');
        $this->postJson(route('clients.workflow.stages.store', $c), ['name' => 'مراجعة', 'role' => 'accountant', 'department' => 'accounts'], $this->headers())->assertRedirect();
        $key = \App\Models\WorkflowStage::where('name', 'مراجعة')->value('key');

        $this->assertSame($boss->id, app(\App\Services\ClientWorkflowService::class)->assignee($key, $c)?->id);
    }

    #[Test]
    public function assigned_employee_without_the_stage_permission_works_on_that_client_only(): void
    {
        $chosen = $this->user('accountant');
        $c = $this->client();
        $other = $this->client();
        $this->open($c, 'visit', $chosen);

        $this->assertFalse($chosen->canStage('visit', 'act'));
        $this->assertTrue($chosen->canStageFor($c, 'visit', 'act'));
        $this->assertFalse($chosen->canStageFor($c, 'visit', 'rewind'));
        $this->assertFalse($chosen->canStageFor($other, 'visit', 'act'));
        $this->actingAs($chosen, 'web');
        $this->postJson(route('clients.workflow.visit-fee', $c), ['amount' => 500], $this->headers())->assertRedirect();
        $this->postJson(route('clients.workflow.visit-fee', $other), ['amount' => 500], $this->headers())->assertForbidden();
    }

    #[Test]
    public function owner_can_complete(): void
    {
        $sales = $this->user('sales');
        $c = $this->client();
        $this->open($c, 'booking', $sales);

        $this->actingAs($sales, 'web');
        $this->complete($c, ['stage' => 'booking', 'visit_at' => '2027-02-01 10:00'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['visit'], $this->openStages($c));
        $this->assertSame('2027-02-01 10:00', ClientAssignment::where('client_id', $c->id)->where('stage', 'booking')->value('meta')['visit_at']);
    }

    #[Test]
    public function non_owner_gets_403(): void
    {
        $c = $this->client();
        $this->open($c, 'booking', $this->user('sales'));

        $this->actingAs($this->user('moderator'), 'web'); // يرى العميل لكنه ليس مسؤول المرحلة
        $this->complete($c, ['visit_at' => '2027-02-01 10:00'])->assertStatus(403);

        $this->assertSame(['booking'], $this->openStages($c));
        $this->assertNull(ClientAssignment::where('client_id', $c->id)->value('meta'));
    }

    #[Test]
    public function assign_is_offered_only_to_users_the_server_accepts(): void
    {
        $c = $this->client();
        foreach (['moderator' => false, 'admin' => true] as $role => $allowed) {
            $this->actingAs($this->user($role), 'web');
            $this->get(route('clients.show', $c), $this->headers())->assertOk()->assertJsonPath('props.can_assign', $allowed);
            $status = $this->patchJson(route('clients.assign', $c), ['assigned_to' => null], $this->headers())->status();
            $this->assertSame($allowed, $status !== 403);
        }
    }

    #[Test]
    public function incomplete_stage_gets_422_with_message(): void
    {
        $engineer = $this->user('site_engineer');
        $c = $this->client();
        $this->open($c, 'visit', $engineer);

        $this->actingAs($engineer, 'web');
        $this->complete($c)->assertStatus(422)->assertJsonValidationErrors(['stage' => 'سجّل رسوم المعاينة المحصّلة من العميل أولاً']);
        $this->assertSame(['visit'], $this->openStages($c));
    }

    #[Test]
    public function booking_complete_requires_visit_at(): void
    {
        $sales = $this->user('sales');
        $c = $this->client();
        $this->open($c, 'booking', $sales);

        $this->actingAs($sales, 'web');
        $this->complete($c, ['stage' => 'booking'])->assertStatus(422)->assertJsonValidationErrors(['stage' => 'حدد تاريخ المعاينة أولاً']);
        $this->complete($c, ['visit_at' => 'ليس تاريخاً'])->assertStatus(422)->assertJsonValidationErrors('visit_at');
        $this->complete($c, ['visit_at' => '2027-02-01'])->assertStatus(422)->assertJsonValidationErrors('visit_at'); // الوقت مطلوب
        $this->assertSame(['booking'], $this->openStages($c));
    }

    #[Test]
    public function double_post_does_not_duplicate(): void
    {
        $sales = $this->user('sales');
        $c = $this->client();
        $this->open($c, 'booking', $sales);

        $this->actingAs($sales, 'web');
        $data = ['stage' => 'booking', 'visit_at' => '2027-02-01 10:00'];
        $this->complete($c, $data)->assertRedirect();
        $this->complete($c, $data)->assertNotFound(); // العميل اختفى عن المبيعات بعد إتمام الموعد

        $this->assertSame(1, ClientAssignment::where('client_id', $c->id)->where('stage', 'visit')->count());
        $this->assertSame(['visit'], $this->openStages($c));
    }

    #[Test]
    public function only_owner_may_upload_stage_file(): void
    {
        Storage::fake('public');
        $owner = $this->user('designer_2d');
        $c = $this->client();
        $this->open($c, 'design2d', $owner);
        $url = route('clients.documents.upload', $c);
        $file = fn () => UploadedFile::fake()->create('plan.dwg', 20);

        $this->actingAs($this->user('moderator'), 'web');
        $this->post($url, ['file' => $file(), 'file_type' => '2d'], $this->headers())->assertStatus(403);
        $this->assertSame(0, ClientDocument::where('client_id', $c->id)->count());

        $this->actingAs($owner, 'web');
        $this->post($url, ['file' => $file(), 'file_type' => '2d'], $this->headers())->assertSessionHasNoErrors();
        $this->assertSame(1, ClientDocument::where('client_id', $c->id)->count());
        $doc = ClientDocument::where('client_id', $c->id)->firstOrFail();
        $this->post(route('clients.documents.review', [$c, $doc]), ['status' => 'approved'], $this->headers())->assertSessionHasNoErrors();
        $this->complete($c)->assertRedirect();
        $this->assertSame(['meeting'], $this->openStages($c));
    }

    #[Test]
    public function everyday_actions_stay_open_to_viewers(): void
    {
        $c = $this->client();
        $this->open($c, 'visit', $this->user('site_engineer'));
        $moderator = $this->user('moderator');
        $this->actingAs($moderator, 'web');

        $this->post(route('clients.notes.store', $c), ['note' => 'ملاحظة'], $this->headers())->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('clients.activities.store', $c), ['type' => 'مكالمة', 'note' => 'اتصلت'], $this->headers())->assertSessionHasNoErrors()->assertRedirect();
        $this->patch(route('clients.lead-status', $c), ['lead_status_id' => LeadStatus::withoutGlobalScopes()->value('id')], $this->headers())->assertSessionHasNoErrors();
        $this->assertSame(1, ClientActivity::where('client_id', $c->id)->where('action', 'مكالمة')->count());
    }

    #[Test]
    public function holder_can_step_back_only_to_the_previous_stage(): void
    {
        $sales = $this->user('sales');
        $engineer = $this->user('site_engineer');
        $c = $this->client();
        $this->open($c, 'data', $sales)->update(['completed_at' => now()]);
        $this->open($c, 'booking', $sales)->update(['completed_at' => now()]);
        $this->open($c, 'visit', $engineer);
        $url = route('clients.workflow.rewind', $c);

        $this->actingAs($this->user('site_engineer'), 'web');
        $this->postJson($url, ['stage' => 'booking'], $this->headers())->assertStatus(403);

        $this->actingAs($engineer, 'web');
        $this->postJson($url, ['stage' => 'data'], $this->headers())->assertStatus(403);
        $this->postJson($url, ['stage' => 'booking'], $this->headers())->assertRedirect();
        $this->assertSame(['booking'], $this->openStages($c));
    }

    #[Test]
    public function admin_can_reassign_and_rewind_but_others_get_403(): void
    {
        $a = $this->user('sales');
        $b = $this->user('sales');
        $c = $this->client();
        $this->open($c, 'booking', $a);
        $url = fn (string $n) => route("clients.workflow.$n", $c);

        $this->actingAs($a, 'web');
        $this->postJson($url('reassign'), ['user_id' => $b->id], $this->headers())->assertStatus(403);
        $this->postJson($url('rewind'), ['stage' => 'data'], $this->headers())->assertStatus(403);

        $this->actingAs($this->user('admin'), 'web');
        $this->postJson($url('reassign'), ['user_id' => $b->id], $this->headers())->assertRedirect();
        $this->assertSame($b->id, ClientAssignment::where('client_id', $c->id)->whereNull('completed_at')->value('user_id'));
        $this->postJson($url('rewind'), ['stage' => 'booking'], $this->headers())->assertStatus(422)->assertJsonValidationErrors('stage');
        $this->postJson($url('rewind'), ['stage' => 'data'], $this->headers())->assertRedirect();
        $this->assertSame(['data'], $this->openStages($c));
    }

    #[Test]
    public function start_is_for_admin_or_moderator_only(): void
    {
        $c = $this->client();

        $sales = $this->user('sales');
        $this->actingAs($sales, 'web');
        $this->postJson(route('clients.workflow.start', $c), ['stage' => 'data'], $this->headers())->assertNotFound(); // ليس عميله
        $c->forceFill(['assigned_to' => $sales->id])->saveQuietly();
        $this->postJson(route('clients.workflow.start', $c), ['stage' => 'data'], $this->headers())->assertStatus(403);
        $c->forceFill(['assigned_to' => null])->saveQuietly();

        $this->actingAs($this->user('moderator'), 'web');
        $this->postJson(route('clients.workflow.start', $c), ['stage' => 'data'], $this->headers())->assertRedirect();
        $this->assertSame(['data'], $this->openStages($c));
    }

    #[Test]
    public function cross_tenant_reassign_target_and_client_are_rejected(): void
    {
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $foreign = User::factory()->create(['role' => 'sales', 'status' => 'active', 'tenant_id' => $other->id]);
        $c = $this->client();
        $this->open($c, 'booking', $this->user('sales'));
        $admin = $this->user('admin');
        $this->actingAs($admin, 'web');

        $this->postJson(route('clients.workflow.reassign', $c), ['user_id' => $foreign->id], $this->headers())->assertStatus(404);

        $foreignClient = Client::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'name' => 'غريب', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $this->postJson(route('clients.workflow.start', $foreignClient), [], $this->headers())->assertStatus(404);
    }

    #[Test]
    public function workflow_label_files_need_the_open_stage_assignee(): void
    {
        Storage::fake('public');
        $acc = $this->user('accountant');
        $c = $this->client();
        $this->open($c, 'offer', $acc);
        $url = route('clients.documents.upload', $c);
        $file = fn () => UploadedFile::fake()->create('plan.dwg', 20);

        $this->actingAs($this->user('accountant'), 'web');
        $this->post($url, ['file' => $file(), 'file_type' => 'العرض'], $this->headers())->assertStatus(403);
        $this->actingAs($this->user('moderator'), 'web');
        $this->post($url, ['file' => $file(), 'file_type' => 'بيانات'], $this->headers())->assertStatus(403);
        $this->assertSame(0, ClientDocument::where('client_id', $c->id)->count());

        $this->actingAs($acc, 'web');
        $this->post($url, ['file' => $file(), 'file_type' => 'العرض'], $this->headers())->assertSessionHasNoErrors();
        $doc = ClientDocument::where('client_id', $c->id)->firstOrFail();

        $this->actingAs($this->user('moderator'), 'web');
        $this->delete(route('clients.documents.delete', [$c, $doc]), [], $this->headers())->assertStatus(403);
        $this->actingAs($this->user('admin'), 'web'); // المحاسب بلا clients.edit فلا يصل لمسار الحذف
        $this->delete(route('clients.documents.delete', [$c, $doc]), [], $this->headers())->assertSessionHasNoErrors();
        $this->assertSame(0, ClientDocument::where('client_id', $c->id)->count());
    }

    #[Test]
    public function journey_step_carries_the_role_title(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->open($c, 'booking', $admin);
        $role = Role::where('slug', \App\Models\WorkflowStage::allFor($c->tenant_id)['booking']['role'])->firstOrFail();

        $steps = $this->actingAs($admin, 'web')->getJson(route('clients.show', $c), $this->headers())->assertOk()->json('props.workflow.steps');

        $this->assertSame($role->name_ar ?: $role->name, collect($steps)->firstWhere('key', 'booking')['role_title']);
    }

    /** دور المكتب الفني لا يفتح صفحة العميل؛ مديره يوزع من صفحة المكتب الفني. */
    #[Test]
    public function technical_office_manager_distributes_from_the_technical_office_page(): void
    {
        $boss = $this->makeManager($this->user('technical_office'), 'technical_office');
        $officer = $this->user('technical_office');
        $accountant = $this->user('accountant');
        $c = $this->client();
        $this->open($c, 'materials', $boss);
        $page = fn () => $this->get("/technical-office/{$c->id}", $this->headers());
        $reassign = fn (User $to) => $this->postJson(route('clients.workflow.reassign', $c), ['user_id' => $to->id], $this->headers());

        $this->actingAs($boss, 'web');
        $this->assertContains($officer->id, array_column($page()->assertOk()->json('props.assignCandidates'), 'id'));
        $reassign($accountant)->assertJsonValidationErrors('to');
        $reassign($officer)->assertRedirect();
        $this->assertSame($officer->id, $this->holderOf($c, 'materials'));
        $page()->assertOk()->assertJsonPath('props.assignee.id', $officer->id)->assertJsonPath('props.canEdit', false);
        // بعد التوزيع يبقى العميل في قائمة المدير باسم من يمسكه
        $list = $this->get('/technical-office', $this->headers())->assertOk()->json('props.requests');
        $this->assertSame([$c->id], array_column($list, 'id'));
        $this->assertStringContainsString($officer->name, $list[0]['holder']);

        // الموظف نفسه لا يوزع
        $this->actingAs($officer, 'web');
        $this->assertNull($page()->assertOk()->json('props.assignCandidates'));
        $this->assertNull($this->get('/technical-office', $this->headers())->json('props.requests.0.holder'));
        $reassign($boss)->assertForbidden();
        $this->assertSame($officer->id, $this->holderOf($c, 'materials'));
    }
}
