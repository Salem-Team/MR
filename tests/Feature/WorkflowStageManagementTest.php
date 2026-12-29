<?php

namespace Tests\Feature;

use App\Http\Controllers\ClientController;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Finance\PriceQuote;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowStageManagementTest extends TestCase
{
    use \Tests\Concerns\MakesDepartmentManager;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => $this->tenant()]);
    }

    private function tenant(): int
    {
        return (int) Tenant::query()->value('id');
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant(), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function user(string $slug, ?int $tenant = null): User
    {
        $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $tenant ?? $this->tenant()]);
        $u->syncRoles([Role::where('slug', $slug)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function url(Client $c, string $path = ''): string
    {
        return "/leads/{$c->id}/workflow/stages{$path}";
    }

    private function open(Client $c, string $stage, User $holder): void
    {
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder->id, 'assigned_at' => now()]);
    }

    #[Test]
    public function admin_adds_renames_reorders_and_deletes_and_complete_follows_the_order(): void
    {
        $admin = $this->user('admin');
        $this->user('sales');
        $client = $this->client();

        $this->actingAs($admin)->post($this->url($client), ['name' => 'مراجعة', 'role' => 'sales'])->assertSessionHasNoErrors();
        $custom = WorkflowStage::query()->where('name', 'مراجعة')->value('key');
        $this->actingAs($admin)->put($this->url($client, '/booking'), ['name' => 'الموعد'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put($this->url($client, "/{$custom}"), ['name' => 'العرض', 'role' => 'sales'])->assertSessionHasErrors('name');

        $keys = array_keys(WorkflowStage::forClient($client->fresh()));
        $order = ['data', $custom, ...array_values(array_diff($keys, ['data', $custom]))];
        $this->actingAs($admin)->post($this->url($client, '/order'), ['keys' => $order])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url($client, '/order'), ['keys' => array_reverse($order)])->assertSessionHasErrors('stage');
        $this->assertSame($order, array_keys(WorkflowStage::forClient($client->fresh())));
        $this->assertSame('الموعد', WorkflowStage::forClient($client->fresh())['booking']['name']);

        $client->forceFill(['phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'المعادي', 'is_qualified' => true])->saveQuietly();
        $this->open($client, 'data', $admin);
        $workflow = app(ClientWorkflowService::class);
        $this->assertSame($custom, $workflow->complete($client, $admin)->stage);

        $this->actingAs($admin)->delete($this->url($client, "/{$custom}"))->assertSessionHasErrors('stage');
        $this->assertSame('booking', $workflow->complete($client, $admin)->stage);
        $this->actingAs($admin)->delete($this->url($client, "/{$custom}"))->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete($this->url($client, '/data'))->assertSessionHasErrors('stage');

        $this->assertFalse(WorkflowStage::forClient($client->fresh())[$custom]['active']);
        $this->assertSame('مراجعة', WorkflowStage::label($this->tenant(), $custom));
        $this->actingAs($admin)->get(route('clients.show', $client))->assertOk();
    }

    /** رحلة مقاول باطن: مراحل بعد العرض حتى التسليم، والعميل يدخل «متابعة» عند العرض لا عند آخر مرحلة. */
    #[Test]
    public function stages_after_the_offer_run_to_the_end(): void
    {
        $admin = $this->user('admin');
        $client = $this->client();
        $status = fn (string $key) => (int) LeadStatus::withoutGlobalScopes()->where('tenant_id', $this->tenant())->where('key', $key)->value('id');
        $client->forceFill(['lead_status_id' => LeadStatus::withoutGlobalScopes()->where('tenant_id', $this->tenant())->where('is_default', true)->value('id')])->saveQuietly();
        $after = ['توقيع العقد', 'تنفيذ الأعمال', 'التسليم النهائي'];
        foreach ($after as $name) {
            $this->actingAs($admin)->post($this->url($client), ['name' => $name, 'role' => 'manager'])->assertSessionHasNoErrors();
        }
        $this->open($client, 'offer', $admin);
        $client->assignments()->sole()->update(['meta' => ['sent_to_client' => true]]);
        $complete = fn () => $this->actingAs($admin)->post("/leads/{$client->id}/workflow/complete", ['stage' => $client->assignments()->whereNull('completed_at')->sole()->stage]);

        $complete()->assertSessionHasErrors('stage'); // بلا عرض سعر
        PriceQuote::create(['tenant_id' => $this->tenant(), 'client_id' => $client->id, 'quote_number' => 'Q-1', 'client_name' => 'عميل', 'quote_date' => now(), 'status' => 'sent', 'subtotal' => 1000, 'total' => 1000]);
        $complete()->assertSessionHasNoErrors();
        $this->assertSame($status('follow_up'), (int) $client->fresh()->lead_status_id);

        // تسجيل الصفقة مكتملة بعد التعاقد لا يقفل مراحل التنفيذ ولا يرجعها «متابعة»
        $client->fresh()->update(['lead_status_id' => $status('done')]);
        foreach ($after as $name) {
            $this->assertSame($name, WorkflowStage::label($this->tenant(), ClientWorkflowService::currentStage($client->assignments()->get())));
            $complete()->assertSessionHasNoErrors();
        }
        $this->assertSame('done', ClientWorkflowService::currentStage($client->assignments()->get()));
        $this->assertSame($status('done'), (int) $client->fresh()->lead_status_id);
        $this->actingAs($admin)->get(route('clients.show', $client))->assertOk();
    }

    #[Test]
    public function a_removed_built_in_stage_can_be_restored_but_a_removed_custom_one_is_gone(): void
    {
        $admin = $this->user('admin');
        $client = $this->client();

        $this->actingAs($admin)->post($this->url($client), ['name' => 'مراجعة', 'role' => 'sales'])->assertSessionHasNoErrors();
        $custom = WorkflowStage::query()->where('name', 'مراجعة')->value('key');
        $this->actingAs($admin)->delete($this->url($client, "/{$custom}"))->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete($this->url($client, '/materials'))->assertSessionHasNoErrors();
        $this->assertSame(['materials'], array_column($this->payload($client, $admin)['stage_admin']['removed'], 'key'));
        WorkflowStage::query()->where('key', $custom)->update(['config' => ['fields' => [['id' => 'f_oldfield', 'label' => 'قديم']]]]);

        $this->actingAs($admin)->post($this->url($client), ['name' => 'حصر الكمية', 'role' => 'sales'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url($client), ['name' => 'مراجعة', 'role' => 'accountant'])->assertSessionHasNoErrors();

        WorkflowStage::forgetCache($this->tenant());
        $flow = array_filter(WorkflowStage::forClient($client->fresh()), fn (array $s) => $s['active']);
        $this->assertSame('technical_office', $flow['materials']['role']); // دور الأساسية ثابت
        $this->assertArrayNotHasKey($custom, $flow);
        $new = collect($flow)->firstWhere('name', 'مراجعة');
        $this->assertSame('accountant', $new['role']);
        $this->assertSame([], $new['fields']); // الاسم نفسه يبدأ مرحلة جديدة نظيفة
    }

    #[Test]
    public function only_the_admin_of_the_clients_tenant_manages_stages(): void
    {
        $client = $this->client();
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active'])->id;

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $sales = $this->user('sales');
        $client->forceFill(['assigned_to' => $sales->id])->saveQuietly();
        $this->actingAs($sales)->post($this->url($client), ['name' => 'مراجعة', 'role' => 'sales'], $headers)->assertForbidden();
        $response = $this->actingAs($this->user('admin', $other))->delete($this->url($client, '/offer'), [], $headers);
        $this->assertContains($response->status(), [403, 404]);
        $this->assertSame(0, WorkflowStage::query()->count());

        $this->actingAs($this->user('admin'))->delete($this->url($client, '/offer'))->assertSessionHasNoErrors();
        $this->assertArrayHasKey('offer', WorkflowStage::flow($other));
    }

    public function test_stage_icon_is_chosen_saved_and_validated(): void
    {
        $c = $this->client();
        $admin = $this->user('superadmin');
        $role = ClientWorkflowService::STAGES['visit'];
        $name = ClientWorkflowService::LABELS['visit'];

        $this->actingAs($admin)->put($this->url($c, '/visit'), ['name' => $name, 'role' => $role, 'icon' => 'tabler-camera'])
            ->assertSessionHasNoErrors();
        $this->assertSame('tabler-camera', collect($this->payload($c, $admin)['steps'])->firstWhere('key', 'visit')['icon']);

        $this->actingAs($admin)->put($this->url($c, '/visit'), ['name' => $name, 'icon' => '<svg>'])
            ->assertSessionHasErrors('icon');
    }

    private function grant(string $role, string ...$actions): void
    {
        Role::where('slug', $role)->firstOrFail()->permissions()->sync(
            Permission::withoutGlobalScopes()->whereIn('slug', ['clients.view', ...array_map(fn ($a) => "clients.stages.{$a}", $actions)])->pluck('id')->all()
        );
    }

    private function payload(Client $c, User $viewer): array
    {
        app()->forgetInstance('workflow_stages.'.$c->tenant_id);

        return (new \ReflectionMethod(ClientController::class, 'workflowPayload'))->invoke(app(ClientController::class), $c->fresh(), $viewer);
    }

    #[Test]
    public function each_stage_permission_is_enforced_for_a_non_admin_role(): void
    {
        $client = $this->client();
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $calls = [
            'add' => fn () => $this->post($this->url($client), ['name' => 'مراجعة '.uniqid(), 'role' => 'sales'], $headers),
            'edit' => fn () => $this->put($this->url($client, '/booking'), ['name' => 'الموعد'], $headers),
            'delete' => fn () => $this->delete($this->url($client, '/offer'), [], $headers),
            'merge' => fn () => $this->delete($this->url($client, '/materials'), ['merge_into' => 'booking'], $headers),
        ];
        $sales = $this->user('sales');
        $client->forceFill(['assigned_to' => $sales->id])->saveQuietly();
        $this->actingAs($sales)->get(route('clients.show', $client))->assertOk();
        foreach (['add' => ['add'], 'edit' => ['edit'], 'delete' => ['delete'], 'merge' => ['delete', 'merge']] as $action => $needs) {
            $all = ['add', 'edit', 'delete', 'merge'];
            foreach ($action === 'merge' ? ['delete', 'merge'] : [$action] as $missing) {
                $this->grant('sales', ...array_diff($all, [$missing]));
                $sales->clearPermissionSlugsCache();
                $this->actingAs($sales->fresh());
                $calls[$action]()->assertForbidden();
            }
            $this->grant('sales', ...$needs);
            $sales->clearPermissionSlugsCache();
            $this->actingAs($sales->fresh());
            $calls[$action]()->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($needs === ['delete', 'merge'], $this->payload($client, $sales->fresh())['stage_admin']['can']['merge']);
        }

        $this->grant('sales');
        $sales->clearPermissionSlugsCache();
        $this->assertNull($this->payload($client, $sales->fresh())['stage_admin']);
        $this->actingAs($sales->fresh())->post($this->url($client, '/order'), ['keys' => ['data']], $headers)->assertForbidden();
    }

    #[Test]
    public function merge_moves_open_clients_keeps_notes_and_files_and_restore_undoes_it(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');
        $designer = $this->makeManager($this->user('designer_2d'), 'technical_office');
        $blind = $this->user('site_engineer');
        $client = $this->client();
        $this->open($client, 'booking', $sales);
        $this->actingAs($admin)->post("/leads/{$client->id}/workflow/note", ['stage' => 'booking', 'note' => 'ملاحظة قديمة']);
        $this->actingAs($admin)->post("/leads/{$client->id}/workflow/note", ['stage' => 'offer', 'note' => 'سعر سري']);
        ClientDocument::create(['tenant_id' => $this->tenant(), 'client_id' => $client->id, 'name' => 'ملف', 'filename' => 'a.pdf', 'original_filename' => 'a.pdf', 'file_path' => 'a.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf', 'file_type' => ClientWorkflowService::LABELS['booking'], 'uploaded_by' => $admin->id]);
        $this->post($this->url($client), ['name' => 'متابعة أولية', 'role' => 'sales']);
        $custom = WorkflowStage::query()->where('name', 'متابعة أولية')->value('key');

        foreach (['data' => 'design2d', 'visit' => 'data', 'booking' => 'booking', 'meeting' => 'nope'] as $key => $into) {
            $response = $this->delete($this->url($client, "/{$key}"), ['merge_into' => $into]);
            $key === 'visit' ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors();
        }
        $this->post($this->url($client), ['key' => 'visit']);
        $this->delete($this->url($client, '/meeting'), ['merge_into' => 'data'])->assertSessionHasNoErrors();

        $open = fn () => ClientAssignment::query()->where('client_id', $client->id)->whereNull('completed_at')->get();

        $this->delete($this->url($client, '/booking'), ['merge_into' => $custom])->assertSessionHasNoErrors();
        $this->assertSame([[$custom, $sales->id]], $open()->map(fn ($a) => [$a->stage, $a->user_id])->all());

        $this->delete($this->url($client, "/{$custom}"), ['merge_into' => 'design2d'])->assertSessionHasNoErrors();
        $this->delete($this->url($client, '/offer'), ['merge_into' => 'design2d'])->assertSessionHasNoErrors();
        $this->assertSame([['design2d', $designer->id]], $open()->map(fn ($a) => [$a->stage, $a->user_id])->all());

        // مسؤول المرحلة المستقبِلة يرفع تحت مرحلة مدموجة فيها
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs($designer)->post("/leads/{$client->id}/documents", ['file' => \Illuminate\Http\UploadedFile::fake()->create('p.pdf', 1, 'application/pdf'), 'name' => 'تكملة', 'file_type' => ClientWorkflowService::LABELS['booking']])
            ->assertSessionHasNoErrors()->assertStatus(302);
        $this->actingAs($admin);

        $payload = $this->payload($client, $admin);
        $step = collect($payload['steps'])->firstWhere('key', 'design2d');
        $this->assertEqualsCanonicalizing(['booking', $custom, 'offer'], $step['merged_keys']);
        $this->assertContains(ClientWorkflowService::LABELS['booking'], $step['file_types']);
        $this->assertContains('ملاحظة قديمة', array_column($payload['stage_notes'], 'note'));
        $this->assertSame(2, ClientDocument::query()->where('client_id', $client->id)->where('file_type', ClientWorkflowService::LABELS['booking'])->count());

        $hidden = $this->payload($client, $blind);
        $this->assertNotContains('offer', collect($hidden['steps'])->firstWhere('key', 'design2d')['merged_keys']);
        $this->assertNotContains('سعر سري', array_column($hidden['stage_notes'], 'note'));
        $this->actingAs($admin)->get(route('clients.show', $client))->assertOk();

        $this->post($this->url($client), ['key' => 'booking'])->assertSessionHasNoErrors();
        $this->assertNull(WorkflowStage::forClient($client->fresh())['booking']['merged_into']);
        $this->assertNotContains('booking', collect($this->payload($client, $admin)['steps'])->firstWhere('key', 'design2d')['merged_keys']);
    }

    #[Test]
    public function renamed_offer_stage_stays_hidden_from_money_blind_users(): void
    {
        $admin = $this->user('admin');
        $blind = $this->user('site_engineer');
        $client = $this->client();
        $this->actingAs($admin)->put($this->url($client, '/offer'), ['name' => 'التسعير النهائي'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post("/leads/{$client->id}/workflow/note", ['stage' => 'offer', 'note' => 'سعر سري'])->assertSessionHasNoErrors();

        $this->assertTrue($blind->isMoneyBlind());
        $this->assertNotContains('offer', app(ClientWorkflowService::class)->visibleStages($blind));
        $this->assertContains(ClientWorkflowService::LABELS['offer'], ClientDocument::hiddenTypesFor($blind));
        $this->assertSame(0, ClientActivity::query()->where('client_id', $client->id)->withoutFinance()->where('description', 'like', '%سعر سري%')->count());
    }
}
