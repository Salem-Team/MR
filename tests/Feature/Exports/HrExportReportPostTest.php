<?php

namespace Tests\Feature\Exports;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * طلب تصدير تقرير الموارد البشرية (JSON حالياً — يمهّد لملف لاحقاً).
 */
class HrExportReportPostTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin);
        $this->superadmin->forceFill(['tenant_id' => 1])->save();
    }

    #[Test]
    public function guest_cannot_post_hr_export_report(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $response = $this->post(route('hr.export-report'), [
            'type' => 'attendance',
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function superadmin_post_valid_export_report_returns_json_success(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->actingAs($this->superadmin, 'web');

        $response = $this->postJson(route('hr.export-report'), [
            'type' => 'attendance',
            'period' => 'month',
            'format' => 'csv',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure(['success', 'message', 'download_url']);
    }

    #[Test]
    public function superadmin_post_invalid_type_returns_validation_error(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->actingAs($this->superadmin, 'web');

        $response = $this->postJson(route('hr.export-report'), [
            'type' => 'not-a-valid-type',
        ]);

        $response->assertStatus(422);
    }
}
