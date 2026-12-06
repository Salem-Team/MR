<?php

namespace Tests\Feature;

use App\Models\ObservabilityErrorLog;
use App\Models\ObservabilitySystemAlert;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * مراقبة النظام (/observability): صلاحية audit_logs.view، سوبر أدمن، ورفض من دون صلاحية.
 */
class ObservabilitySuperadminAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->superadmin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->staff = User::where('email', 'staff@demo.com')->firstOrFail();
    }

    #[Test]
    public function superadmin_has_audit_logs_view_permission(): void
    {
        $this->assertTrue($this->superadmin->can('audit_logs.view'));
        $this->assertTrue($this->superadmin->isSuperAdmin());
    }

    #[Test]
    public function guest_is_redirected_from_observability(): void
    {
        $response = $this->get('/observability');
        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function staff_without_audit_permission_cannot_access_observability(): void
    {
        $this->assertFalse($this->staff->can('audit_logs.view'));

        $this->actingAs($this->staff, 'web');
        // طلب JSON يمر عبر معالج الاستثناءات فيُعاد 403 صريح (بدون محاولة عرض قالب HTML قد يفشل في بيئة الاختبار)
        $this->get('/observability', ['Accept' => 'application/json'])->assertForbidden();
    }

    #[Test]
    public function admin_with_audit_logs_permission_can_open_observability(): void
    {
        $admin = User::where('email', 'admin@demo.com')->firstOrFail();
        $this->assertTrue($admin->can('audit_logs.view'));
        $this->assertFalse($admin->isSuperAdmin());

        $this->actingAs($admin, 'web');
        $this->get('/observability')->assertOk()->assertInertia(
            fn ($page) => $page->component('pages/apps/observability/Dashboard')
        );
    }

    #[Test]
    public function superadmin_can_open_dashboard_errors_alerts_and_api(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $this->get('/observability')->assertOk()->assertInertia(
            fn ($page) => $page->component('pages/apps/observability/Dashboard')
        );

        $this->get('/observability/errors')->assertOk()->assertInertia(
            fn ($page) => $page->component('pages/apps/observability/Errors')
        );

        $this->get('/observability/alerts')->assertOk()->assertInertia(
            fn ($page) => $page->component('pages/apps/observability/Alerts')
        );

        $this->get('/observability/api/dashboard', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonStructure([
                'unresolved_errors_count',
                'unacknowledged_alerts_count',
                'recent_errors',
                'recent_alerts',
                'recent_activity',
                'metrics',
            ]);
    }

    #[Test]
    public function superadmin_can_resolve_error_and_acknowledge_alert(): void
    {
        if (! Schema::hasTable('observability_error_logs') || ! Schema::hasTable('observability_system_alerts')) {
            $this->markTestSkipped('observability tables not migrated');
        }

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->actingAs($this->superadmin, 'web');

        $error = ObservabilityErrorLog::create([
            'error_type' => 'feature_test',
            'severity' => 'warning',
            'message' => 'Observability test error',
            'resolved' => false,
        ]);

        $this->get(route('observability.errors.show', $error))->assertOk()->assertInertia(
            fn ($page) => $page->component('pages/apps/observability/ErrorShow')
        );

        $this->post(route('observability.errors.resolve', $error))->assertRedirect(route('observability.errors'));
        $error->refresh();
        $this->assertTrue($error->resolved);
        $this->assertNotNull($error->resolved_at);
        $this->assertSame($this->superadmin->id, (int) $error->resolved_by);

        $alert = ObservabilitySystemAlert::create([
            'type' => 'feature_test',
            'severity' => 'info',
            'title' => 'Test alert',
            'message' => 'Ack test',
            'acknowledged' => false,
        ]);

        $this->from('/observability/alerts')
            ->post(route('observability.alerts.acknowledge', $alert))
            ->assertRedirect();
        $alert->refresh();
        $this->assertTrue($alert->acknowledged);
        $this->assertNotNull($alert->acknowledged_at);
        $this->assertSame($this->superadmin->id, (int) $alert->acknowledged_by);
    }
}
