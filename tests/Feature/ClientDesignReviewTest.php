<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** رد العميل على نسخ تصميم 2D وشرط إنهاء المعاينة. */
class ClientDesignReviewTest extends TestCase
{
    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
    }

    private function user(string $slug): User
    {
        $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $this->tenant]);
        $u->syncRoles([Role::where('slug', $slug)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function doc(Client $c, User $by, string $type = '2d'): ClientDocument
    {
        return ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $this->tenant, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => $type, 'uploaded_by' => $by->id]);
    }

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    }

    #[Test]
    public function review_rules_versions_and_stage_gate(): void
    {
        $eng = $this->user('site_engineer');
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'ع', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'design2d', 'user_id' => $eng->id, 'assigned_at' => now(), 'meta' => ['fee_free' => true]]);
        $v1 = $this->doc($c, $eng);
        $this->doc($c, $eng, '3d');
        $v2 = $this->doc($c, $eng);
        $review = fn (ClientDocument $d, array $data) => $this->postJson(route('clients.documents.review', [$c, $d]), $data);
        $complete = fn () => $this->postJson(route('clients.workflow.complete', $c), ['stage' => 'design2d']);

        $this->actingAs($this->user('moderator'), 'web');
        $review($v2, ['status' => 'approved'])->assertStatus(403);

        $this->actingAs($eng, 'web');
        $review($v1, ['status' => 'approved'])->assertJsonValidationErrors('status');
        $review($v2, ['status' => 'revision'])->assertJsonValidationErrors('note');
        $review($v2, ['status' => 'revision', 'note' => 'غيّر المطبخ'])->assertRedirect();
        $complete()->assertJsonValidationErrors('stage');
        $review($v2, ['status' => 'approved'])->assertRedirect();
        $this->assertNull($v2->fresh()->review_note);

        // نسخة جديدة غير مراجعة تحجب الإنهاء من جديد
        $v3 = $this->doc($c, $eng);
        $complete()->assertJsonValidationErrors('stage');

        $docs = collect($this->get(route('clients.show', $c), $this->headers())->assertOk()->json('props.documents'))->keyBy('id');
        $this->assertSame([1, 2, 3], [$docs[$v1->id]['version'], $docs[$v2->id]['version'], $docs[$v3->id]['version']]);
        $this->assertSame([$v3->id], $docs->where('can_review', true)->keys()->all());

        $this->actingAs($this->user('admin'), 'web');
        $review($v3, ['status' => 'approved'])->assertRedirect();
        $this->actingAs($eng, 'web');
        $complete()->assertSessionHasNoErrors();
        $this->assertSame('meeting', $c->assignments()->whereNull('completed_at')->value('stage'));

        // بعد خروج العميل من تصميم 2D لم يعد المهندس يسجل رداً
        $review($v3, ['status' => 'approved'])->assertStatus(403);

        // المكتب الفني يرى نسخة 2D المعتمدة فقط
        // المكتب الفني يفتح بعد اجتماع المالك
        app(\App\Services\ClientWorkflowService::class)->complete($c, $this->user('admin'), 'meeting', ['meeting_at' => '2026-12-20 10:00', 'held_at' => '2026-12-20 11:00', 'cost_type' => 'boq']);
        $c->assignments()->whereNull('completed_at')->update(['stage' => 'materials']); // مرحلتا 3D مغطاتان في ClientThreeDStagesTest
        $this->actingAs($this->user('admin'), 'web');
        $files = collect($this->get(route('technical-office.show', $c), $this->headers())->assertOk()->json('props.documents'));
        $this->assertSame([$v3->id], $files->where('file_type', '2D معتمد')->pluck('id')->all());
        $this->assertNotContains($v1->id, $files->pluck('id')->all());
    }
}
