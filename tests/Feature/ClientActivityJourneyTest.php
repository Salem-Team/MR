<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientJourneyStage;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientActivityJourneyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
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
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => auth()->user()?->tenant_id, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function stage(string $key): LeadStatus
    {
        return LeadStatus::withoutGlobalScopes()->where('key', $key)->firstOrFail();
    }

    #[Test]
    public function activity_saves_follow_up_and_status_and_empty_date_keeps_follow_up(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $url = route('clients.activities.store', $client);

        $this->post($url, ['type' => 'مكالمة', 'note' => 'اتصلنا', 'follow_up_at' => '2027-01-15', 'lead_status_id' => $this->stage('done')->id], $this->headers())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'اجتماع', 'note' => 'اجتمعنا', 'follow_up_at' => '', 'lead_status_id' => null], $this->headers())
            ->assertRedirect()->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('2027-01-15', $client->follow_up_at->format('Y-m-d'));
        $this->assertSame($this->stage('done')->id, $client->lead_status_id);
        $this->assertSame('', ClientActivity::where('client_id', $client->id)->where('action', 'مكالمة')->sole()->description);
        $props = $this->get(route('clients.show', $client), $this->headers())->assertOk()->json('props');
        $this->assertSame(['اجتمعنا', 'اتصلنا'], array_column($props['note_history'], 'note'));
        $this->assertNotContains('note', array_column($props['activities'], 'action'));
        $this->assertSame(1, ClientActivity::where('client_id', $client->id)->where('action', 'اجتماع')->count());
        $this->assertSame(1, ClientActivity::where('client_id', $client->id)->where('action', 'follow_up_changed')->count());

        // «لم يحدد» يمسح الموعد صراحةً
        $this->post($url, ['type' => 'مكالمة', 'note' => 'بدون موعد', 'follow_up_at' => null, 'no_follow_up' => true], $this->headers())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($client->refresh()->follow_up_at);
    }

    #[Test]
    public function old_activity_text_is_moved_to_notes_once(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $old = $client->activities()->create(['action' => 'مكالمة', 'description' => 'قديمة', 'created_at' => now()->subDays(2)]);
        $client->addNote('أحدث');
        $migration = require database_path('migrations/2026_12_14_120000_move_activity_notes_to_client_notes.php');

        $migration->up();
        $migration->up();

        $this->assertSame('', $old->fresh()->description);
        $this->assertSame('أحدث', $client->fresh()->notes);
        $props = $this->get(route('clients.show', $client), $this->headers())->assertOk()->json('props');
        $this->assertSame(['أحدث', 'قديمة'], array_column($props['note_history'], 'note'));
    }

    #[Test]
    public function changing_the_stage_is_logged_once_with_who_and_from_to(): void
    {
        $user = $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $client->update(['lead_status_id' => $this->stage('follow_up')->id]);
        ClientActivity::where('client_id', $client->id)->delete();
        $done = $this->stage('done');

        $url = route('clients.lead-status', $client);
        $this->patch($url, ['lead_status_id' => $done->id], $this->headers())->assertSessionHasNoErrors();
        $this->patch($url, ['lead_status_id' => $done->id], $this->headers())->assertSessionHasNoErrors();

        $log = ClientActivity::where('client_id', $client->id)->where('action', 'lead_status_changed')->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('تم تغيير المرحلة من '.$this->stage('follow_up')->name.' إلى '.$done->name, $log->description);
    }

    #[Test]
    public function invalid_type_status_or_empty_note_is_rejected(): void
    {
        $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();

        $this->post(route('clients.activities.store', $client), ['type' => 'x', 'note' => '', 'lead_status_id' => 999999], $this->headers())
            ->assertStatus(422)->assertJsonValidationErrors(['type', 'note', 'lead_status_id']);
        $this->assertSame(0, ClientActivity::where('client_id', $client->id)->count());
    }

    #[Test]
    public function journey_stage_is_saved_then_updated_without_duplicate(): void
    {
        $this->userWith(['clients.view', 'clients.edit', 'clients.stage.visit.act']);
        $client = $this->client();
        $url = route('clients.journey.update', [$client, 'site_visit']);

        $this->put($url, ['completed_at' => '2027-01-10', 'note' => 'تمت'], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->put($url, ['completed_at' => '2027-01-12', 'note' => ''], $this->headers())->assertRedirect()->assertSessionHasNoErrors();

        $row = ClientJourneyStage::where('client_id', $client->id)->sole();
        $this->assertSame('2027-01-12', $row->completed_at->format('Y-m-d'));
        $this->assertNull($row->note);
        $this->assertSame(2, ClientActivity::where('client_id', $client->id)->where('action', 'journey_updated')->count());
        $this->get(route('clients.show', $client), $this->headers())
            ->assertJsonCount(5, 'props.journey')->assertJsonPath('props.journey.0.completed_at', '2027-01-12');

        $this->put(route('clients.journey.update', [$client, 'nope']), [], $this->headers())->assertStatus(404);

        $client->forceDelete();
        $this->assertSame(0, ClientJourneyStage::withoutGlobalScopes()->count());
    }

    #[Test]
    public function journey_stages_accept_files_but_not_scripts(): void
    {
        Storage::fake('public');
        $this->userWith(['clients.view', 'clients.edit', 'clients.stage.visit.act']);
        $client = $this->client();
        $url = route('clients.documents.upload', $client);
        $type = ClientJourneyStage::STAGES['design'];

        $this->post($url, ['file' => UploadedFile::fake()->create('plan.dwg', 20000), 'file_type' => $type], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['file' => UploadedFile::fake()->create('x.html', 1), 'file_type' => $type], $this->headers())->assertJsonValidationErrors('file');
        foreach (ClientJourneyStage::STAGES as $label) {
            $this->post($url, ['file' => UploadedFile::fake()->create('boq.xlsx', 15000), 'file_type' => $label], $this->headers())->assertRedirect()->assertSessionHasNoErrors();
        }
        // خارج مراحل الرحلة تبقى قيود المستندات كما هي
        $this->post($url, ['file' => UploadedFile::fake()->create('plan.dwg', 1)], $this->headers())->assertJsonValidationErrors('file');

        $this->assertSame(1 + count(ClientJourneyStage::STAGES), $client->documents()->count());
    }

    #[Test]
    public function writing_requires_clients_edit(): void
    {
        $this->userWith(['clients.view']);
        $client = $this->client();

        $this->post(route('clients.activities.store', $client), ['type' => 'مكالمة', 'note' => 'x'], $this->headers())->assertStatus(403);
        $this->put(route('clients.journey.update', [$client, 'boq']), ['note' => 'x'], $this->headers())->assertStatus(403);
    }

    #[Test]
    public function lost_status_requires_loss_reason_when_enabled(): void
    {
        \App\Models\ModuleSetting::set('crm.require_loss_reason', true);
        $this->userWith(['clients.view', 'clients.edit']);
        $client = $this->client();
        $lost = \App\Models\LeadStatus::query()->where('key', 'lost')->value('id');
        $payload = ['type' => 'مكالمة', 'note' => 'x', 'lead_status_id' => $lost];

        $this->post(route('clients.activities.store', $client), $payload, $this->headers())->assertJsonValidationErrors('loss_reason');
        $this->post(route('clients.activities.store', $client), $payload + ['loss_reason' => 'السعر'], $this->headers())->assertSessionHasNoErrors();
        $this->assertSame('السعر', $client->refresh()->loss_reason);
    }
}
