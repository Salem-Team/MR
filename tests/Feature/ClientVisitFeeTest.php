<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Finance\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FillsInspectionCard;
use Tests\TestCase;

/** رسوم المعاينة: التسجيل، تأكيد المحاسب (دفعة واحدة)، شرط إنهاء المعاينة، المعاينة المجانية. */
class ClientVisitFeeTest extends TestCase
{
    use FillsInspectionCard;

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

    private function visitClient(User $eng): Client
    {
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل المعاينة', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'visit', 'user_id' => $eng->id, 'assigned_at' => now()]);
        ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $this->tenant, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => '2d', 'review_status' => 'approved', 'uploaded_by' => $eng->id]);

        return $c;
    }

    private function props(string $url): array
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props');
    }

    #[Test]
    public function record_confirm_once_and_gate(): void
    {
        $eng = $this->user('site_engineer');
        $acc = $this->user('accountant');
        $c = $this->visitClient($eng);
        $record = fn ($amount) => $this->postJson(route('clients.workflow.visit-fee', $c), ['amount' => $amount]);
        $complete = fn () => $this->postJson(route('clients.workflow.complete', $c), ['stage' => 'visit']);

        $this->actingAs($this->user('moderator'), 'web');
        $record(100)->assertStatus(403);

        $this->actingAs($eng, 'web');
        $complete()->assertJsonValidationErrors('stage');
        $record(0)->assertJsonValidationErrors('amount');
        $record(400)->assertRedirect();
        $record(500)->assertRedirect();
        $this->postJson(route('clients.workflow.visit-free', $c))->assertStatus(403);
        $row = $c->assignments()->firstOrFail();
        $confirm = fn ($amount) => $this->postJson(route('finance.visit-fees.confirm', $row->id), ['amount' => $amount]);
        $confirm(500)->assertStatus(403);
        $this->assertSame(500.0, (float) $this->props(route('clients.show', $c))['workflow']['visit_fee']['amount']);
        $this->assertGreaterThan(0, $acc->notifications()->count());

        $this->actingAs($this->user('moderator'), 'web');
        $this->assertNull($this->props(route('clients.show', $c))['workflow']['visit_fee']['amount']);

        // المرحلة تنتهي بالمبلغ المسجل دون انتظار المحاسب، ويؤكده لاحقاً
        $this->actingAs($eng, 'web');
        $this->fillCard($c);
        $complete()->assertSessionHasNoErrors();
        $this->assertSame('design2d', $c->assignments()->whereNull('completed_at')->value('stage'));

        $this->actingAs($acc, 'web');
        $pending = $this->props(route('finance.workflow-queue'))['visitFees'];
        $this->assertSame([$eng->name], array_column($pending, 'engineer'));
        $confirm(400)->assertJsonValidationErrors('amount');
        // بدون فترة مالية لا تُسجل دفعة
        $confirm(500)->assertJsonValidationErrors('amount');
        $this->assertSame(0, Payment::where('client_id', $c->id)->count());
        \App\Models\Finance\FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $confirm(500)->assertRedirect();
        $confirm(500)->assertRedirect();
        $this->assertSame(1, Payment::where('client_id', $c->id)->count());
        $payment = Payment::where('client_id', $c->id)->first();
        $this->assertSame(['completed', 'عميل المعاينة', 500.0], [$payment->status, $payment->client_name, (float) $payment->amount]);
        $this->assertSame([], $this->props(route('finance.workflow-queue'))['visitFees']);
        $this->assertSame(0, ClientActivity::where('client_id', $c->id)->where('description', 'like', '%500%')->count());

        $this->actingAs($eng, 'web');
        $record(600)->assertStatus(403);
    }

    #[Test]
    public function admin_free_visit_lifts_fee_requirement(): void
    {
        $eng = $this->user('site_engineer');
        $c = $this->visitClient($eng);

        $this->actingAs($this->user('admin'), 'web');
        $this->postJson(route('clients.workflow.visit-free', $c))->assertRedirect();
        $this->actingAs($eng, 'web');
        $this->postJson(route('clients.workflow.visit-fee', $c), ['amount' => 100])->assertJsonValidationErrors('amount');
        $this->postJson(route('clients.workflow.complete', $c), ['stage' => 'visit'])->assertSessionHasNoErrors();
        $this->assertSame(0, Payment::where('client_id', $c->id)->count());
    }

    #[Test]
    public function visit_fee_and_3d_price_reach_the_client_statement_before_and_after_the_accountant(): void
    {
        $eng = $this->user('site_engineer');
        $acc = $this->user('accountant');
        $c = $this->visitClient($eng);
        \App\Models\Finance\FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $workflow = app(\App\Services\ClientWorkflowService::class);
        $statement = function () use ($c) {
            $s = app(\App\Services\Finance\ReportService::class)->getClientStatement($c->id);

            return [count($s['transactions']), $s['total_debit'], $s['total_credit'], $s['closing_balance']];
        };

        $this->actingAs($eng, 'web');
        $workflow->recordVisitFee($c, 500, $eng);
        $this->assertSame([2, 500.0, 500.0, 0.0], $statement());

        // التأكيد يستبدل السطر المعلّق بالدفعة ولا يكرره
        $this->actingAs($acc, 'web');
        $visit = $c->assignments()->firstOrFail();
        $workflow->confirmVisitFee($visit, 500, $acc);
        $this->assertSame([2, 500.0, 500.0, 0.0], $statement());

        $visit->update(['completed_at' => now()]);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'price3d', 'user_id' => $acc->id, 'assigned_at' => now()]);
        $workflow->recordPrice3d($c, 3000, $acc);
        $this->assertSame([3, 3500.0, 500.0, 3000.0], $statement());
        $workflow->payPrice3d($c, 3000, $acc);
        $this->assertSame([4, 3500.0, 3500.0, 0.0], $statement());
    }
}
