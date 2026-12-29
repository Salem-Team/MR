<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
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
}
