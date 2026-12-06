<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ExportQaE2EParameterizedPathsCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    #[Test]
    public function export_command_writes_json_with_at_least_user_routes(): void
    {
        $rel = 'storage/app/qa-e2e-parameterized-test.json';
        $path = storage_path('app/qa-e2e-parameterized-test.json');
        if (File::exists($path)) {
            File::delete($path);
        }

        $this->artisan('qa:export-e2e-parameterized-paths', ['--output' => $rel])->assertExitCode(0);

        $this->assertFileExists($path);
        $urls = json_decode(File::get($path), true);
        $this->assertIsArray($urls);
        $this->assertNotEmpty($urls, 'Expected at least one resolved URL (e.g. user.show) after UserSeeder');
        $this->assertTrue(
            collect($urls)->contains(fn ($u) => is_string($u) && str_contains($u, '/user/')),
            'Expected /user/{id} path for superadmin smoke export',
        );
    }
}
