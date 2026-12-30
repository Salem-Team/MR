<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientShowAssignmentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $role)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function row(Client $c, string $stage, ?User $holder, bool $done = false): ClientAssignment
    {
        return ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now(), 'completed_at' => $done ? now() : null]);
    }

    private function props(User $u, Client $c): array
    {
        return $this->actingAs($u, 'web')->getJson(route('clients.show', $c), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('props');
    }

    #[Test]
    public function show_exposes_assignments_with_user_and_times(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');
        $c = $this->client();
        $this->row($c, 'data', $admin, true);
        $this->row($c, 'booking', $sales);

        $p = $this->props($admin, $c);

        $this->assertSame(['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials', 'boq_pricing', 'offer'], $p['visible_stages']);
        $this->assertSame(['data', 'booking'], array_column($p['workflow']['assignments'], 'stage'));
        $this->assertSame($sales->name, $p['workflow']['assignments'][1]['user']);
        $this->assertNotNull($p['workflow']['assignments'][0]['completed_at']);
        $this->assertNotNull($p['workflow']['assignments'][1]['assigned_at']);
        $this->assertTrue($p['can_workflow']);
        $this->assertFalse($p['can_start_journey']);
        $this->assertTrue($p['can_manage_workflow']);
    }

    #[Test]
    public function rows_closed_by_rewind_are_flagged_returned(): void
    {
        $c = $this->client();
        $this->row($c, 'data', null, true);
        $this->row($c, 'booking', null, true);
        $this->row($c, 'data', null, true);
        $this->row($c, 'offer', null, true)->update(['meta' => ['sent_to_client' => true]]);
        $this->row($c, 'booking', null);

        $p = $this->props($this->user('admin'), $c);

        $this->assertSame([false, true, false, false, false], array_column($p['workflow']['assignments'], 'returned'));
    }

    #[Test]
    public function old_client_exposes_can_start_journey_for_admin_only(): void
    {
        $c = $this->client();

        $this->assertTrue($this->props($this->user('admin'), $c)['can_start_journey']);
        $this->assertFalse($this->props($this->user('moderator'), $c)['can_start_journey']);
    }

    #[Test]
    public function money_blind_role_gets_no_offer_stage_and_cannot_start_journey(): void
    {
        $eng = $this->user('site_engineer');
        $c = $this->client();
        $this->row($c, 'visit', $eng);
        $this->row($c, 'offer', $this->user('accountant'));

        $p = $this->props($eng, $c);

        $this->assertNotContains('offer', $p['visible_stages']);
        $this->assertNotContains('offer', array_column($p['workflow']['assignments'], 'stage'));
        $this->assertFalse($p['can_start_journey']);
        $this->assertTrue($p['can_workflow']);
    }

    #[Test]
    public function non_assignee_cannot_workflow(): void
    {
        $c = $this->client();
        $this->row($c, 'visit', $this->user('site_engineer'));

        $this->assertFalse($this->props($this->user('moderator'), $c)['can_workflow']);
    }

    #[Test]
    public function show_documents_hide_finance_files_from_money_blind_role(): void
    {
        $c = $this->client();
        foreach (['2d' => 'تصميم', 'تسعير' => 'عرض', 'العرض' => 'عقد'] as $type => $name) {
            \App\Models\ClientDocument::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => $name, 'filename' => $name.'.pdf', 'original_filename' => $name.'.pdf', 'file_path' => 'x/'.$name.'.pdf', 'file_size' => 1, 'mime_type' => 'application/pdf', 'file_type' => $type, 'uploaded_by' => $this->user('admin')->id]);
        }

        $eng = $this->user('site_engineer');
        $this->row($c, 'visit', $eng);

        $this->assertSame(['2d'], array_column($this->props($eng, $c)['documents'], 'file_type'));
        $this->assertSame(1, $this->props($eng, $c)['stats']['documents_count']);
        $this->assertCount(3, $this->props($this->user('admin'), $c)['documents']);
    }
}
