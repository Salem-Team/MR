<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientStageFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Storage::fake('public');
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

    private function clientAt(string $stage, User $holder): Client
    {
        $c = Client::create(['tenant_id' => $this->tenant(), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder->id, 'assigned_at' => now()]);

        return $c;
    }

    private function define(User $admin, string $stage, array $fields, array $conditions = []): array
    {
        $this->actingAs($admin)->put("/system/settings/stage-fields/{$stage}", ['fields' => $fields, 'conditions' => $conditions])->assertSessionHasNoErrors();
        WorkflowStage::forgetCache($this->tenant());

        return array_column(WorkflowStage::allFor($this->tenant())[$stage]['fields'], 'id', 'label');
    }

    private function complete(Client $c, User $by, string $stage)
    {
        return $this->actingAs($by)->post("/leads/{$c->id}/workflow/complete", ['stage' => $stage]);
    }

    private function fill(Client $c, User $by, string $stage, array $data)
    {
        return $this->actingAs($by)->post("/leads/{$c->id}/workflow/fields", ['stage' => $stage] + $data);
    }

    private function openStage(Client $c): string
    {
        return ClientAssignment::query()->where('client_id', $c->id)->whereNull('completed_at')->value('stage');
    }

    #[Test]
    public function admin_defines_fields_required_ones_block_and_values_persist(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('technical_office');
        $ids = $this->define($admin, 'materials', [
            ['label' => 'ملف', 'type' => 'files', 'state' => 'required'],
            ['label' => 'اختيار', 'type' => 'choice', 'state' => 'required', 'options' => ['أ', 'ب']],
            ['label' => 'مخفي', 'type' => 'text', 'state' => 'hidden'],
        ], [['key' => 'materials', 'on' => false]]);
        $client = $this->clientAt('materials', $holder);

        $this->complete($client, $holder, 'materials')->assertSessionHasErrors(['stage' => 'أكمل الحقل المطلوب «ملف» أولاً']);
        $this->fill($client, $holder, 'materials', ['values' => [$ids['اختيار'] => 'ج']])->assertSessionHasErrors('values.'.$ids['اختيار']);
        $this->fill($client, $holder, 'materials', ['files' => [$ids['ملف'] => [UploadedFile::fake()->create('a.exe', 1)]]])->assertSessionHasErrors('files.'.$ids['ملف'].'.0');
        $this->fill($client, $holder, 'materials', [
            'values' => [$ids['اختيار'] => 'ب'],
            'files' => [$ids['ملف'] => [UploadedFile::fake()->create('plan.dwg', 10)]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($holder)->get("/technical-office/{$client->id}")->assertOk()->assertSee('plan.dwg');
        $this->complete($client, $holder, 'materials')->assertSessionHasNoErrors();

        $this->assertNotSame('materials', $this->openStage($client));
        $values = ClientAssignment::query()->where('client_id', $client->id)->where('stage', 'materials')->first()->meta['fields'];
        $this->assertSame('ب', $values[$ids['اختيار']]);
        $this->assertTrue(ClientDocument::query()->whereKey($values[$ids['ملف']])->exists());
        $this->actingAs($admin)->get("/leads/{$client->id}")->assertOk()->assertSee('plan.dwg');
    }

    #[Test]
    public function only_who_can_act_on_the_stage_writes_values_or_edits_settings(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('technical_office');
        $other = $this->user('technical_office');
        $ids = $this->define($admin, 'materials', [['label' => 'نص', 'type' => 'text', 'state' => 'optional']]);
        $client = $this->clientAt('materials', $holder);

        $this->fill($client, $other, 'materials', ['values' => [$ids['نص'] => 'x']])->assertRedirectContains('/unauthorized');
        $this->fill($client, $holder, 'offer', ['values' => []])->assertSessionHasErrors('stage');
        $this->assertNull(ClientAssignment::query()->where('client_id', $client->id)->first()->meta);
        $this->actingAs($holder)->put('/system/settings/stage-fields/materials', ['fields' => [], 'conditions' => []])->assertForbidden();
    }

    #[Test]
    public function defaults_are_unchanged_and_a_disabled_condition_no_longer_blocks(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('designer_2d');
        $client = $this->clientAt('design2d', $holder);

        $this->complete($client, $holder, 'design2d')->assertSessionHasErrors(['stage' => 'لا يمكن إنهاء تصميم 2D قبل موافقة العميل على آخر نسخة منه']);
        $this->define($admin, 'design2d', [], [['key' => 'approval_2d', 'on' => false]]);
        $this->complete($client, $holder, 'design2d')->assertSessionHasNoErrors();

        $this->assertNotSame('design2d', $this->openStage($client));
    }

    #[Test]
    public function a_money_field_reaches_the_books_once_when_the_accountant_confirms(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('technical_office');
        $accountant = $this->user('accountant');
        $id = $this->define($admin, 'materials', [['label' => 'معرفة التكلفة', 'type' => 'money', 'state' => 'required']], [['key' => 'materials', 'on' => false]])['معرفة التكلفة'];
        $client = $this->clientAt('materials', $holder);
        $props = fn (string $url) => $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props');
        $queue = fn () => $props(route('finance.workflow-queue'))['stageAmounts'];
        $payments = fn () => Payment::where('client_id', $client->id)->where('status', 'completed');

        foreach ([0, -5, 'x'] as $bad) {
            $this->fill($client, $holder, 'materials', ['values' => [$id => $bad]])->assertSessionHasErrors('values.'.$id);
        }
        $this->fill($client, $holder, 'materials', ['values' => [$id => 2000]])->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, $accountant->notifications()->count());
        $this->assertSame(0, $payments()->count());
        $confirm = fn (User $by, float $amount) => $this->actingAs($by)->postJson(route('finance.stage-amounts.confirm', [ClientAssignment::query()->where('client_id', $client->id)->where('stage', 'materials')->max('id'), $id]), ['amount' => $amount]);
        $confirm($holder, 2000)->assertForbidden();
        $this->complete($client, $holder, 'materials')->assertSessionHasNoErrors();

        $this->actingAs($accountant);
        $this->assertSame([['معرفة التكلفة', 2000]], array_map(fn ($r) => [$r['label'], $r['amount']], $queue()));
        FiscalPeriod::create(['tenant_id' => $this->tenant(), 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $confirm($accountant, 1500)->assertJsonValidationErrors('amount');
        $confirm($accountant, 2000)->assertRedirect();
        $confirm($accountant, 2000)->assertRedirect();
        $this->assertSame([2000.0], $payments()->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertSame([], $queue());

        // إعادة المرحلة لا تحصّل المبلغ مرة ثانية ولا تسمح بتغييره
        app(\App\Services\ClientWorkflowService::class)->rewind($client, 'materials', $admin);
        $this->actingAs($accountant);
        $this->assertSame([], $queue());
        $this->fill($client, $admin, 'materials', ['values' => [$id => 3000]])->assertSessionHasErrors('values.'.$id);

        // إلغاء الدفعة يعيد المبلغ لطابور المحاسب
        $payments()->first()->update(['status' => 'cancelled']);
        $this->actingAs($accountant);
        $this->assertCount(1, $queue());
        $row = ClientAssignment::query()->where('client_id', $client->id)->where('stage', 'materials')->latest('id')->firstOrFail();
        $confirm($accountant, 2000)->assertRedirect();
        $this->assertSame(1, $payments()->count());

        // من لا يرى الأرقام لا يصله المبلغ
        $blind = $this->user('technical_office');
        $docs = collect();
        $this->assertArrayNotHasKey($id, \App\Services\StageFieldsService::values($this->tenant(), $row, $docs, $blind));
        $this->assertArrayHasKey($id, \App\Services\StageFieldsService::values($this->tenant(), $row, $docs, $accountant));
    }

    #[Test]
    public function an_added_stage_takes_any_field_type_and_can_go_back(): void
    {
        $admin = $this->user('admin');
        $client = $this->clientAt('materials', $admin);
        $this->actingAs($admin)->post("/leads/{$client->id}/workflow/stages", ['name' => 'مرحلة مضافة', 'role' => 'admin'])->assertSessionHasNoErrors();
        $key = WorkflowStage::query()->where('tenant_id', $this->tenant())->where('name', 'مرحلة مضافة')->value('key');
        $types = ['text' => 'نص', 'link' => 'https://example.com/a', 'number' => 7, 'money' => 2000, 'choice' => 'أ', 'checkbox' => true, 'datetime' => '2026-12-29 10:00', 'location' => 'القاهرة'];
        $ids = $this->define($admin, $key, collect($types)->map(fn ($v, $t) => ['label' => $t, 'type' => $t, 'state' => 'required', 'options' => $t === 'choice' ? ['أ'] : []])->values()->all());
        ClientAssignment::query()->where('client_id', $client->id)->update(['completed_at' => now()]);
        ClientAssignment::create(['tenant_id' => $this->tenant(), 'client_id' => $client->id, 'stage' => $key, 'user_id' => $admin->id, 'assigned_at' => now()]);

        $this->complete($client, $admin, $key)->assertSessionHasErrors();
        $this->fill($client, $admin, $key, ['values' => [$ids['link'] => 'javascript:alert(1)']])->assertSessionHasErrors('values.'.$ids['link']);
        $this->fill($client, $admin, $key, ['values' => collect($types)->mapWithKeys(fn ($v, $t) => [$ids[$t] => $v])->all()])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('clients.workflow.rewind', $client), ['stage' => 'materials'])->assertSessionHasNoErrors();
        $this->assertSame('materials', $client->assignments()->whereNull('completed_at')->value('stage'));
    }

    #[Test]
    public function a_stage_role_must_belong_to_its_department(): void
    {
        $admin = $this->user('admin');
        $client = $this->clientAt('materials', $admin);
        $add = fn (string $name, string $role, ?string $department) => $this->actingAs($admin)->post("/leads/{$client->id}/workflow/stages", compact('name', 'role', 'department'));

        $add('أ', 'accountant', 'technical_office')->assertSessionHasErrors('role');
        $add('أ', 'sales', 'technical_office')->assertSessionHasErrors('role');
        $add('أ', 'designer_3d', 'technical_office')->assertSessionHasNoErrors();
        $add('ب', 'sales', null)->assertSessionHasNoErrors();

        $key = WorkflowStage::query()->where('name', 'أ')->value('key');
        $save = fn (array $data) => $this->put("/system/settings/stage-fields/{$key}", ['fields' => [], 'conditions' => []] + $data);
        $save(['department' => 'accounts', 'role' => 'site_engineer'])->assertSessionHasErrors('role');
        $save(['department' => 'accounts', 'role' => 'accountant'])->assertSessionHasNoErrors();
        WorkflowStage::forgetCache($this->tenant());
        $this->assertSame(['accountant', 'accounts'], [WorkflowStage::allFor($this->tenant())[$key]['role'], WorkflowStage::allFor($this->tenant())[$key]['department']]);

        $roles = collect(\App\Services\ClientWorkflowService::roleChoices())->groupBy('department');
        $this->assertEqualsCanonicalizing(['site_engineer', 'designer_2d', 'designer_3d', 'technical_office'], $roles['technical_office']->pluck('value')->all());
    }

    #[Test]
    public function admin_changes_the_department_of_a_built_in_stage(): void
    {
        $admin = $this->user('admin');
        $svc = app(\App\Services\ClientWorkflowService::class);
        $client = $this->clientAt('visit', $admin);
        $save = function (array $data) use ($admin) {
            $r = $this->actingAs($admin)->put('/system/settings/stage-fields/design2d', $data + ['fields' => [], 'conditions' => []]);
            WorkflowStage::forgetCache($this->tenant());

            return $r;
        };

        $this->assertSame('المكتب الفني', $svc->nextStage($client, 'visit')['department']);
        $save(['department' => 'accounts'])->assertSessionHasNoErrors();
        $this->assertSame('الحسابات', $svc->nextStage($client, 'visit')['department']);
        $save([]); // حفظ الحقول وحدها لا يمس القسم
        $this->assertSame('الحسابات', $svc->nextStage($client, 'visit')['department']);
        $save(['department' => null]);
        $this->assertNull($svc->nextStage($client, 'visit')['department']);
        $save(['department' => 'x'])->assertSessionHasErrors('department');
    }
}
