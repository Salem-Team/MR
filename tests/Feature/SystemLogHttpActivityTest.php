<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تسجيل طلبات الويب في audit_logs لعرضها في /system-log.
 */
class SystemLogHttpActivityTest extends TestCase
{
    #[Test]
    public function authenticated_post_creates_web_request_audit_row(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->actingAs($user, 'web');

        $before = AuditLog::where('model_type', 'web_request')->count();

        $this->postJson(route('hr.export-report'), [
            'type' => 'attendance',
            'period' => 'month',
        ])->assertOk();

        $after = AuditLog::where('model_type', 'web_request')->count();
        $this->assertGreaterThan($before, $after);

        $log = AuditLog::where('model_type', 'web_request')
            ->where('action', 'http_post')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('hr.export-report', (string) $log->description);
        $this->assertIsArray($log->new_values);
        $this->assertSame('POST', $log->new_values['http_method'] ?? null);
        $this->assertSame(200, $log->new_values['status'] ?? null);
    }

    #[Test]
    public function http_activity_can_be_disabled_via_config(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        config(['audit.http_activity.enabled' => false]);

        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->actingAs($user, 'web');

        $before = AuditLog::where('model_type', 'web_request')->count();

        $this->postJson(route('hr.export-report'), [
            'type' => 'attendance',
            'period' => 'month',
        ])->assertOk();

        $this->assertSame($before, AuditLog::where('model_type', 'web_request')->count());
    }
}
