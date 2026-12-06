<?php

namespace Tests\Feature\Exports;

use App\Exports\SimpleTableExport;
use App\Models\User;
use App\Services\Export\StructuredListExportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class HrEmployeesExportQualityTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->superadmin->forceFill(['tenant_id' => 1])->save();
    }

    #[Test]
    public function employees_export_csv_is_downloadable(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/hr/employees')
            ->get(route('hr.employees.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function employees_export_excel_is_downloadable(): void
    {
        $service = app(StructuredListExportService::class);
        $data = $service->resolve('employees', [], (int) $this->superadmin->id);
        $this->assertIsArray($data);
        $this->assertNotEmpty($data['rows'] ?? []);

        $response = Excel::download(
            new SimpleTableExport($data['columns'], $data['rows'], $data['title']),
            'employees_test.xlsx'
        );

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertStringContainsString('.xlsx', (string) $response->getFile()?->getFilename());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function employees_export_pdf_is_downloadable_with_pdf_content_type(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/hr/employees')
            ->get(route('hr.employees.export', ['format' => 'pdf']));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function employees_export_print_contains_branding_logo_and_report_title(): void
    {
        // Force fallback to data-uri when public logo is unavailable.
        config()->set('export.logo_public_path', 'missing-logo-file.png');
        $displayName = branding()->displayName();
        $logoUrl = branding()->logoLightUrl();

        $this->actingAs($this->superadmin, 'web');

        $response = $this->from('/hr/employees')
            ->get(route('hr.employees.export', ['format' => 'print']));

        $response->assertOk();
        $response->assertSee('تقرير الموظفين');
        $response->assertSee($displayName);
        $response->assertSee('alt="شعار '.$displayName.'"', false);
        $content = $response->getContent() ?: '';
        $this->assertTrue(
            str_contains($content, 'data:image/')
                || str_contains($content, $logoUrl)
                || str_contains($content, '/logo.svg'),
            'Expected print export branding logo source to be available (data URI or public logo URL).'
        );
    }
}
