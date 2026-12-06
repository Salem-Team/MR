<?php

namespace Tests\Feature\Exports;

use App\Models\Client;
use App\Models\User;
use App\Support\Pdf\PdfExportHelper;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تصدير ملف العميل الكامل: صلاحية clients.export والاستجابة لصيغة الجدول.
 */
class ClientProfileExportTest extends TestCase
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
        $this->superadmin->forceFill(['tenant_id' => 1])->save();
    }

    #[Test]
    public function guest_cannot_access_client_profile_export(): void
    {
        $client = Client::create([
            'tenant_id' => 1,
            'name' => 'Test Client',
            'email' => 'test-client-export@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        $response = $this->get(route('clients.export-client', ['client' => $client->id]).'?format=excel');

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function superadmin_downloads_excel_bundle_for_client_profile(): void
    {
        $client = Client::create([
            'tenant_id' => 1,
            'name' => 'Export Co',
            'email' => 'export-co@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get(route('clients.export-client', ['client' => $client->id]).'?format=excel');

        $response->assertOk();
        $this->assertStringContainsString('application/', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition', ''));
    }

    #[Test]
    public function superadmin_gets_printable_html_client_profile_with_rtl_and_arabic_labels(): void
    {
        $client = Client::create([
            'tenant_id' => 1,
            'name' => 'سالم',
            'email' => 'salem-print@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get(route('clients.export-client', ['client' => $client->id]).'?format=html');

        $response->assertOk();
        $this->assertStringContainsString('text/html', strtolower((string) $response->headers->get('Content-Type')));
        $body = (string) $response->getContent();
        $this->assertStringContainsString('dir="rtl"', $body);
        $this->assertStringContainsString('بيانات العميل', $body);
        $this->assertStringContainsString('سالم', $body);
        $this->assertStringContainsString('طباعة', $body);
    }

    #[Test]
    public function superadmin_downloads_pdf_for_client_profile_binary(): void
    {
        $client = Client::create([
            'tenant_id' => 1,
            'name' => 'عميل PDF',
            'email' => 'pdf-client@example.com',
            'status' => Client::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->superadmin, 'web');

        $response = $this->get(route('clients.export-client', ['client' => $client->id]).'?format=pdf');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $response->headers->get('Content-Type')));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    #[Test]
    public function dompdf_arabic_helper_rewrites_arabic_for_pdf_engine(): void
    {
        $raw = 'بيانات العميل';
        $shaped = PdfExportHelper::dompdfArabic($raw);
        $this->assertNotSame($raw, $shaped);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $shaped);
    }
}
