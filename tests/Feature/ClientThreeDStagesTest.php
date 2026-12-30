<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** مرحلتا 3D: الدفع قبل الإنهاء، إخفاء المبلغ، رفع نسخ التصميم وموافقة العميل على آخرها. */
class ClientThreeDStagesTest extends TestCase
{
    use \Tests\Concerns\MakesDepartmentManager;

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

    private function headers(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    }

    private function props(Client $c): array
    {
        return $this->get(route('clients.show', $c), $this->headers())->assertOk()->json('props');
    }

    #[Test]
    public function pay_first_then_approve_latest_3d(): void
    {
        Storage::fake('public');
        $acc = $this->user('accountant');
        $designer = $this->makeManager($this->user('designer_3d'), 'technical_office');
        $secretary = $this->user('owner_secretary');
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل 3D', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'meeting', 'user_id' => $secretary->id, 'assigned_at' => now(), 'completed_at' => now()]);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'price3d', 'user_id' => $acc->id, 'assigned_at' => now()]);
        $complete = fn (string $stage) => $this->postJson(route('clients.workflow.complete', $c), ['stage' => $stage]);
        $record = fn ($amount) => $this->postJson(route('clients.workflow.price3d', $c), ['amount' => $amount]);
        $pay = fn ($amount) => $this->postJson(route('clients.workflow.price3d-paid', $c), ['amount' => $amount]);

        $this->actingAs($secretary, 'web');
        $record(900)->assertStatus(403);

        $this->actingAs($acc, 'web');
        $complete('price3d')->assertJsonValidationErrors('stage');
        $record(0)->assertJsonValidationErrors('amount');
        // عرض 3D المحفوظ قبل تسجيل المبلغ يملأ الحقل بإجماليه
        $early = \App\Models\Finance\PriceQuote::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'client_name' => $c->name, 'items' => [], 'subtotal' => 900, 'total' => 900, 'quote_date' => now(), 'status' => 'draft', 'offer' => ['subtitle' => 'x'], 'created_by' => $acc->id]);
        $price = $this->props($c)['workflow']['price3d'];
        $this->assertSame([false, 900.0], [$price['recorded'], (float) $price['amount']]);
        $early->forceDelete();
        $record(900)->assertRedirect();
        $complete('price3d')->assertJsonValidationErrors('stage');
        $pay(800)->assertJsonValidationErrors('amount');
        $pay(900)->assertJsonValidationErrors('amount'); // لا فترة مالية
        $this->assertSame(0, Payment::where('client_id', $c->id)->count());
        FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $collector = $this->user('accountant');
        $this->actingAs($collector, 'web');
        $pay(900)->assertRedirect();
        $pay(900)->assertRedirect();
        // المحاسب الذي استلم المبلغ هو الذي ينهي المرحلة
        $this->assertSame($collector->id, (int) $c->assignments()->whereNull('completed_at')->value('user_id'));
        // زر عرض السعر: لمن يملك صلاحيته فقط، ولا يُحسب العرض العادي عرض 3D
        $quote = fn (?array $offer) => \App\Models\Finance\PriceQuote::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'client_name' => $c->name, 'items' => [], 'subtotal' => 900, 'total' => 900, 'quote_date' => now(), 'status' => 'draft', 'offer' => $offer, 'created_by' => $collector->id]);
        $quote(null);
        $this->assertNull($this->props($c)['workflow']['price3d']['quote_id']);
        $offer3d = $quote(['subtitle' => 'x']);
        $quote(null);
        $this->assertSame($offer3d->id, $this->props($c)['workflow']['price3d']['quote_id']);
        $this->assertSame([900.0], Payment::where('client_id', $c->id)->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $record(950)->assertJsonValidationErrors('amount');
        $this->assertSame(0, ClientActivity::where('client_id', $c->id)->where('description', 'like', '%900%')->count());
        $complete('price3d')->assertSessionHasNoErrors();
        $this->assertSame([$designer->id, 'design3d'], array_values($c->assignments()->whereNull('completed_at')->first(['user_id', 'stage'])->only(['user_id', 'stage'])));

        foreach ([$secretary, $designer] as $blind) {
            $this->actingAs($blind, 'web');
            $price = $this->props($c)['workflow']['price3d'];
            $this->assertSame([true, null], [$price['paid'], $price['amount']]);
            $this->assertSame([null, false], [$price['quote_id'], $price['can_create_quote']]);
        }

        $label = ClientWorkflowService::LABELS['design3d'];
        $upload = fn () => $this->post(route('clients.documents.upload', $c), ['file' => UploadedFile::fake()->create('v.pdf', 20), 'file_type' => $label], $this->headers())->assertSessionHasNoErrors();
        $review = fn (ClientDocument $d, string $status) => $this->post(route('clients.documents.review', [$c, $d]), ['status' => $status, 'note' => 'ملاحظة'], $this->headers());

        $this->actingAs($designer, 'web');
        $upload();
        $first = ClientDocument::where('client_id', $c->id)->firstOrFail();
        $review($first, 'revision')->assertSessionHasNoErrors();
        $complete('design3d')->assertJsonValidationErrors('stage');
        $upload();
        $complete('design3d')->assertJsonValidationErrors('stage');
        $review($first, 'approved')->assertSessionHasErrors('status');
        $latest = ClientDocument::where('client_id', $c->id)->latest('id')->first();
        $docs = collect($this->props($c)['documents'])->keyBy('id');
        $this->assertSame([2, true], [$docs[$latest->id]['version'], $docs[$latest->id]['can_review']]);
        $review($latest, 'approved')->assertSessionHasNoErrors();
        $complete('design3d')->assertSessionHasNoErrors();
        $complete('shop_drawing')->assertSessionHasNoErrors();
        $this->assertSame('materials', $c->assignments()->whereNull('completed_at')->value('stage'));
        // العرض المالي يرجع لنفس المحاسب الذي استلم رسوم الـ3D
        $boss = $this->makeManager($this->user('accountant'), 'accounts');
        $this->assertSame($boss->id, app(\App\Services\ClientWorkflowService::class)->assignee('offer', $c->fresh())?->id);
    }
}
