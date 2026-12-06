<?php

namespace Tests\Feature\Exports;

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات مسار التصدير المهيكل (CSV / رفض الصيغة / ضيف).
 */
class StructuredListExportResponderTest extends TestCase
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
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    #[Test]
    public function branches_csv_export_returns_attachment_when_data_exists(): void
    {
        $this->superadmin->forceFill(['tenant_id' => 1])->save();

        Branch::create([
            'tenant_id' => 1,
            'name' => 'Export Test Branch',
            'code' => 'ETB01',
            'is_active' => true,
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get(route('branches.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $disposition = $response->headers->get('Content-Disposition', '');
        $this->assertStringContainsString('attachment', $disposition);
    }

    #[Test]
    public function branches_export_invalid_format_redirects_with_error(): void
    {
        $this->superadmin->forceFill(['tenant_id' => 1])->save();

        Branch::create([
            'tenant_id' => 1,
            'name' => 'B',
            'code' => 'B1',
            'is_active' => true,
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get('/branches/export?format=rtf');

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    #[Test]
    public function branches_export_redirects_guest(): void
    {
        $response = $this->get('/branches/export?format=csv');

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }
}
