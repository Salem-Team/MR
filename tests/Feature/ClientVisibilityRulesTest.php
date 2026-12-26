<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientVisibilityRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(RolesAndPermissionsSeeder::class);
        // كما تمنحها هجرة الإنتاج للمبيعات
        Role::where('slug', 'sales')->firstOrFail()->permissions()->syncWithoutDetaching(Permission::where('slug', 'leads.view')->pluck('id'));
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => $this->tenant()]);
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

    private function client(array $attrs = []): Client
    {
        return Client::create($attrs + ['tenant_id' => $this->tenant(), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function row(Client $c, string $stage, ?User $holder, bool $done = false): ClientAssignment
    {
        return ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now(), 'completed_at' => $done ? now() : null]);
    }

    /** أسماء العملاء الظاهرة للمستخدم في القائمة والـ API. */
    private function listed(User $u): array
    {
        $ids = fn (string $url) => collect($this->actingAs($u, 'web')->get($url)->assertOk()->viewData('page')['props']['clients']['data'])->pluck('id');
        $web = $ids('/leads')->merge($u->can('leads.view') ? $ids('/leads?potential=1') : [])->sort()->values()->all();
        $this->assertSame($web, Client::query()->orderBy('id')->pluck('id')->all());

        return $web;
    }

    #[Test]
    public function portal_client_sees_only_their_own_record(): void
    {
        $portal = $this->user('client');
        $mine = $this->client(['email' => strtoupper($portal->email)]);
        $other = $this->client();

        // حساب البوابة محصور في صفحته: القائمة تعيد توجيهه إليها
        $this->actingAs($portal, 'web')->get('/leads')->assertRedirect(route('clients.show', $mine->id));
        $this->assertSame([$mine->id], Client::query()->pluck('id')->all());
        $this->actingAs($portal)->get("/leads/{$mine->id}")->assertOk();
        $this->actingAs($portal)->get("/leads/{$other->id}")->assertNotFound();
        $this->actingAs($portal)->getJson("/api/v1/clients/{$other->id}")->assertNotFound();
        $this->actingAs($portal)->getJson('/api/v1/clients')->assertForbidden();
        foreach (['/projects', '/work/contracts', '/finance/invoices'] as $url) {
            $this->assertContains($this->actingAs($portal)->get($url)->status(), [200, 302, 403], $url);
        }
    }

    /** معرفات ما تعرضه الصفحة للمستخدم. */
    private function page(User $u, string $url): array
    {
        return collect($this->actingAs($u, 'web')->get($url)->assertOk()->viewData('page')['props']['clients']['data'])->pluck('id')->sort()->values()->all();
    }

    #[Test]
    public function sales_sees_only_own_clients_and_loses_them_between_visit_and_contract(): void
    {
        $sales = $this->user('sales');
        $colleague = $this->user('sales');
        $engineer = $this->user('site_engineer');
        $admin = $this->user('admin');
        $client = $this->client(['assigned_to' => $sales->id]);
        $theirs = $this->client(['assigned_to' => $colleague->id]);
        $this->row($client, 'data', null, true);
        $this->row($client, 'booking', $sales);
        $this->row($theirs, 'booking', $colleague);

        $this->assertSame([$client->id], $this->page($sales, '/leads?potential=1'));
        $this->assertFalse($this->menuShowsClientsPage($sales));
        $this->actingAs($sales, 'web')->get('/leads')->assertRedirect(route('clients.index', ['potential' => 1]));
        $this->actingAs($sales, 'web')->get('/leads?potential=all')->assertRedirect(route('clients.index', ['potential' => 1]));
        $this->actingAs($sales, 'web')->get("/leads/{$theirs->id}")->assertNotFound();
        $this->actingAs($sales)->getJson("/api/v1/clients/{$theirs->id}")->assertNotFound();

        ClientAssignment::where('client_id', $client->id)->where('stage', 'booking')->update(['completed_at' => now()]);
        $this->row($client, 'visit', $engineer);

        $this->assertSame([], $this->page($sales, '/leads?potential=1'));
        $this->actingAs($sales, 'web')->get("/leads/{$client->id}")->assertNotFound();
        $this->assertSame([$client->id], $this->page($admin, '/leads'));
        $this->assertSame([$theirs->id], $this->page($admin, '/leads?potential=1'));

        $contract = Contract::create(['tenant_id' => $this->tenant(), 'client_id' => $client->id, 'subject' => 'عقد', 'title' => 'عقد', 'status' => 'active', 'start_date' => now(), 'value' => 1]);
        $this->assertSame([$client->id], $this->page($sales, '/leads?potential=1'));
        $show = $this->actingAs($sales, 'web')->get("/leads/{$client->id}")->assertOk()->viewData('page')['props']['client'];
        $this->assertTrue($show['signed']);
        $this->assertTrue($show['read_only']);
        $this->actingAs($sales, 'web')->post("/leads/{$client->id}/notes", ['note' => 'x'])->assertForbidden();
        $this->actingAs($sales, 'web')->delete("/leads/{$client->id}")->assertForbidden();
        $contract->delete();

        // بصلاحية صفحة العملاء: يرى عملاءه فيها (عرض فقط بعد المعاينة) دون عملاء زملائه
        $this->grantClientsPage($sales);
        $this->assertTrue($this->menuShowsClientsPage($sales));
        $this->assertSame([$client->id], $this->page($sales, '/leads'));
        $this->assertSame([], $this->page($sales, '/leads?potential=1'));
        $this->actingAs($sales, 'web')->post("/leads/{$client->id}/workflow/complete")->assertForbidden();
    }

    /** القائمة الجانبية تظهر «العملاء» بهذه الصلاحية المشتركة. */
    private function menuShowsClientsPage(User $u): bool
    {
        $props = $this->actingAs($u, 'web')->get('/leads?potential=1')->assertOk()->viewData('page')['props'];

        return in_array('clients.view', $props['auth']['user']['permissions'], true);
    }

    private function grantClientsPage(User $u): void
    {
        Role::where('slug', 'sales')->firstOrFail()->permissions()->syncWithoutDetaching(Permission::where('slug', 'clients.view')->pluck('id'));
        Cache::forget('app_permission_slugs');
        $u->clearPermissionSlugsCache();
        $u->unsetRelations();
        \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($u->id); // صفحة الأدوار تفعلها عند الحفظ
        $this->assertTrue($u->can('clients.view'));
    }

    #[Test]
    public function clients_and_leads_permissions_are_separate(): void
    {
        $sales = $this->user('sales');

        $this->assertTrue($sales->can('leads.view'));
        $this->assertFalse($sales->can('clients.view'));
        $this->assertFalse($this->menuShowsClientsPage($sales));
        $this->actingAs($sales, 'web')->get('/leads')->assertRedirect(route('clients.index', ['potential' => 1]));

        $role = Role::where('slug', 'sales')->firstOrFail();
        $role->permissions()->detach(Permission::where('slug', 'leads.view')->value('id'));
        $this->grantClientsPage($sales);
        $sales->refresh();

        $this->actingAs($sales, 'web')->get('/leads')->assertOk();
        $this->actingAs($sales, 'web')->get('/leads?potential=1')->assertForbidden();
    }

    #[Test]
    public function a_client_added_by_sales_is_recorded_as_theirs(): void
    {
        $sales = $this->user('sales');
        $this->actingAs($sales);

        $this->assertSame($sales->id, (int) $this->client()->assigned_to);
    }

    #[Test]
    public function completing_booking_sends_sales_to_the_list_instead_of_a_blocked_page(): void
    {
        $sales = $this->user('sales');
        $this->user('site_engineer');
        $this->user('admin');
        $client = $this->client(['assigned_to' => $sales->id, 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'المعادي']);
        $this->row($client, 'booking', $sales)->update(['meta' => ['visit_at' => now()->addDay()->toDateTimeString()]]);

        $this->actingAs($sales)->from("/leads/{$client->id}")->post("/leads/{$client->id}/workflow/complete")->assertSessionHasNoErrors()->assertRedirect(route('clients.index'))->assertSessionHas('success');
    }

    #[Test]
    public function potential_clients_need_the_permission_even_by_url(): void
    {
        $client = $this->client();
        $this->row($client, 'data', null);
        $employee = $this->user('designer_2d');

        $this->assertFalse($employee->can('view', $client));
        $this->assertTrue($this->user('admin')->can('view', $client));
    }

    #[Test]
    public function technical_office_uploads_and_notes_only_on_the_stage_it_holds(): void
    {
        Storage::fake('public');
        $office = $this->user('technical_office');
        $client = $this->client();
        $this->row($client, 'materials', $office);
        $type = ClientWorkflowService::LABELS['materials'];

        $this->actingAs($office)->get("/technical-office/{$client->id}")->assertOk();
        $this->actingAs($office)->post("/leads/{$client->id}/documents", ['file_type' => $type, 'file' => UploadedFile::fake()->create('a.pdf', 10)])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, ClientDocument::where('client_id', $client->id)->count());
        $this->actingAs($office)->post("/leads/{$client->id}/workflow/note", ['stage' => 'materials', 'note' => 'ملاحظة'])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($office)->post("/leads/{$client->id}/documents", ['file_type' => ClientWorkflowService::LABELS['offer'], 'file' => UploadedFile::fake()->create('b.pdf', 10)])->assertForbidden();
        $this->actingAs($office)->post("/leads/{$client->id}/documents", ['file' => UploadedFile::fake()->create('c.pdf', 10)])->assertForbidden();
        $this->actingAs($office)->post("/leads/{$client->id}/workflow/note", ['stage' => 'visit', 'note' => 'x'])->assertForbidden();
        $this->actingAs($office)->post("/leads/{$client->id}/notes", ['note' => 'x'])->assertForbidden();
        $this->assertSame(1, ClientDocument::where('client_id', $client->id)->count());

        // مرحلة مضافة مسندة لدوره: نفس الصفحة، دون أدوات الخامات
        $custom = $this->client();
        $this->actingAs($this->user('admin'))->post("/leads/{$custom->id}/workflow/stages", ['name' => 'مراجعة فنية', 'role' => 'technical_office'])->assertSessionHasNoErrors();
        $this->row($custom, WorkflowStage::query()->where('name', 'مراجعة فنية')->value('key'), $office);
        $this->actingAs($office)->get("/technical-office/{$custom->id}")->assertOk();
        $this->actingAs($office)->post("/leads/{$custom->id}/documents", ['file_type' => 'مراجعة فنية', 'file' => UploadedFile::fake()->create('d.pdf', 10)])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($office)->post("/technical-office/{$custom->id}/materials", ['name' => 'x', 'unit' => 'م', 'quantity' => 1])->assertForbidden();
    }

    #[Test]
    public function merging_booking_into_visit_without_an_engineer_falls_back_to_an_admin(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');
        $client = $this->client();
        $this->row($client, 'booking', $sales);

        $this->actingAs($admin)->delete("/leads/{$client->id}/workflow/stages/booking", ['merge_into' => 'visit'])->assertSessionHasNoErrors();

        $open = ClientAssignment::where('client_id', $client->id)->whereNull('completed_at')->sole();
        $this->assertSame(['visit', $admin->id], [$open->stage, (int) $open->user_id]);
    }
}
