<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\LeadStatus;
use App\Models\ModuleSetting;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientModeratorSalesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function user(string $slug, array $attrs = []): User
    {
        $user = User::factory()->create($attrs + ['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    #[Test]
    public function new_user_inherits_creator_tenant_so_he_can_be_assigned(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin, 'web');

        $created = User::factory()->create(['role' => 'moderator', 'status' => 'active']);

        $this->assertSame((int) $admin->tenant_id, (int) $created->fresh()->tenant_id);
    }

    #[Test]
    public function moderator_has_only_lead_permissions(): void
    {
        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'notifications.view', 'clients.view', 'clients.create', 'clients.edit'],
            Role::where('slug', 'moderator')->firstOrFail()->permissions()->pluck('slug')->all()
        );
        $client = $this->client();
        $this->actingAs($this->user('moderator'), 'web');

        $this->post(route('clients.qualify', $client), [], $this->headers())->assertRedirect();
        $this->assertTrue($client->fresh()->is_qualified);
        $this->delete(route('clients.destroy', $client), [], $this->headers())->assertForbidden();
    }

    #[Test]
    public function new_client_goes_to_moderator_and_employee_sees_it_after_transfer(): void
    {
        $this->user('moderator', ['status' => 'inactive']);
        $moderator = $this->user('moderator');
        $employee = $this->user('employee');
        $client = $this->client();
        $this->assertSame($moderator->id, (int) $client->assigned_to);

        $this->actingAs($employee, 'web');
        $this->get(route('clients.show', $client), $this->headers())->assertForbidden();

        $this->actingAs($moderator, 'web');
        $client->qualify();
        $this->post(route('clients.transfer-to-sales', $client), ['assigned_to' => $employee->id], $this->headers())->assertSessionHasNoErrors();

        $this->actingAs($employee->fresh(), 'web');
        $this->assertTrue($employee->can('view', $client->fresh()));
        $this->assertTrue(Client::query()->whereAccessibleToEmployeeViaProjects($employee)->whereKey($client->id)->exists());
    }

    #[Test]
    public function sales_role_sees_and_edits_only_assigned_clients(): void
    {
        $this->user('moderator');
        $sales = $this->user('sales');
        $mine = $this->client();
        $mine->update(['assigned_to' => $sales->id]);
        $other = $this->client();
        $this->actingAs($sales, 'web');

        $this->get(route('clients.show', $mine), $this->headers())->assertOk();
        $this->get(route('clients.show', $other), $this->headers())->assertForbidden();
        $this->delete(route('clients.destroy', $mine), [], $this->headers())->assertForbidden();
        $this->post(route('clients.store'), ['name' => 'x', 'status' => 'prospect'], $this->headers())->assertForbidden();
    }

    #[Test]
    public function lost_or_done_stage_cannot_be_default(): void
    {
        $this->actingAs($this->user('superadmin'), 'web');
        $lost = LeadStatus::withoutGlobalScopes()->where('key', 'lost')->firstOrFail();

        $this->put(route('clients.lead-statuses.update', $lost), [
            'name' => 'خسارة', 'name_en' => 'Lost', 'color' => 'error', 'sort_order' => 4,
            'is_default' => true, 'is_active' => true, 'probability' => 0, 'expected_days' => 0,
        ], $this->headers())->assertStatus(422)->assertJsonValidationErrors('is_default');
    }

    #[Test]
    public function transfer_requires_qualified_client_and_same_tenant_owner(): void
    {
        Notification::fake();
        $client = $this->client();
        $owner = $this->user('staff');
        $foreign = $this->user('staff', ['tenant_id' => Tenant::create(['name' => 'آخر', 'slug' => 'other'])->id]);
        $this->actingAs($this->user('moderator'), 'web');
        $url = route('clients.transfer-to-sales', $client);

        $this->post($url, ['assigned_to' => $owner->id], $this->headers())->assertStatus(422)->assertJsonValidationErrors('assigned_to');
        $client->qualify();
        $this->post($url, ['assigned_to' => $foreign->id], $this->headers())->assertStatus(422)->assertJsonValidationErrors('assigned_to');
        Notification::assertNothingSent();

        $this->post($url, ['assigned_to' => $owner->id], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($owner->id, (int) $client->fresh()->assigned_to);
        $this->assertTrue(ClientActivity::where('client_id', $client->id)->where('action', 'transferred_to_sales')->exists());
        Notification::assertSentTo($owner, SystemNotification::class);

        $this->actingAs($this->user('employee'), 'web');
        $this->post($url, ['assigned_to' => $owner->id], $this->headers())->assertForbidden();
    }

    #[Test]
    public function inline_stage_change_to_lost_requires_reason_when_enabled(): void
    {
        ModuleSetting::set('crm.require_loss_reason', true);
        $this->actingAs($this->user('moderator'), 'web');
        $client = $this->client();
        $lost = LeadStatus::withoutGlobalScopes()->where('key', 'lost')->value('id');
        $url = route('clients.lead-status', $client);

        $this->patch($url, ['lead_status_id' => $lost], $this->headers())->assertStatus(422)->assertJsonValidationErrors('loss_reason');
        $this->assertNull($client->fresh()->lead_status_id);
        $this->patch($url, ['lead_status_id' => $lost, 'loss_reason' => 'السعر'], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('السعر', $client->fresh()->loss_reason);
    }

    #[Test]
    public function contact_fields_are_validated_and_normalized(): void
    {
        $this->actingAs($this->user('moderator'), 'web');
        $base = ['name' => 'عميل', 'email' => 'c@example.com', 'status' => 'prospect'];

        $this->post(route('clients.store'), $base + ['whatsapp' => 'abc', 'facebook' => 'javascript:alert(1)', 'instagram' => 'https://evil.test/x'], $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors(['whatsapp', 'facebook', 'instagram']);

        $this->post(route('clients.store'), $base + ['whatsapp' => '+20 101 234 5678', 'facebook' => 'facebook.com/page', 'instagram' => 'https://www.instagram.com/acc'], $this->headers())
            ->assertRedirect()->assertSessionHasNoErrors();
        $client = Client::where('email', 'c@example.com')->firstOrFail();
        $this->assertSame('https://facebook.com/page', $client->facebook);
        $this->assertSame('+20 101 234 5678', $client->whatsapp);
    }
}
