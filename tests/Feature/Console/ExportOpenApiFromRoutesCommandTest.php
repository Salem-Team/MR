<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Tests\TestCase;

final class ExportOpenApiFromRoutesCommandTest extends TestCase
{
    public function test_exports_valid_openapi_json_with_paths(): void
    {
        $target = storage_path('framework/testing/openapi-route-stub-test.json');
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (is_file($target)) {
            unlink($target);
        }

        $this->artisan('openapi:export', ['--output' => $target])
            ->assertSuccessful();

        $this->assertFileExists($target);
        $decoded = json_decode((string) file_get_contents($target), true);
        $this->assertIsArray($decoded);
        $this->assertSame('3.0.3', $decoded['openapi']);
        $this->assertArrayHasKey('paths', $decoded);
        $this->assertGreaterThan(5, count($decoded['paths']));
        $this->assertArrayHasKey('/api/health', $decoded['paths']);
        $this->assertArrayHasKey('components', $decoded);
        $this->assertArrayHasKey('responses', $decoded['components']);
        $this->assertArrayHasKey('Unauthorized', $decoded['components']['responses']);
        $healthGet = $decoded['paths']['/api/health']['get'] ?? null;
        $this->assertIsArray($healthGet);
        $this->assertArrayHasKey('responses', $healthGet);
        $this->assertArrayHasKey('200', $healthGet['responses']);
    }

    public function test_only_api_filters_web_routes(): void
    {
        $target = storage_path('framework/testing/openapi-api-only-test.json');
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (is_file($target)) {
            unlink($target);
        }

        $this->artisan('openapi:export', ['--output' => $target, '--only-api' => true])
            ->assertSuccessful();

        $decoded = json_decode((string) file_get_contents($target), true);
        $this->assertIsArray($decoded);
        foreach (array_keys($decoded['paths']) as $p) {
            $this->assertStringStartsWith('api', ltrim((string) $p, '/'));
        }

        $login = $decoded['paths']['/api/v1/auth/login']['post'] ?? null;
        $this->assertIsArray($login);
        $this->assertArrayHasKey('requestBody', $login);
        $this->assertArrayHasKey('responses', $login);
        $this->assertArrayHasKey('201', $login['responses']);

        $healthGet = $decoded['paths']['/api/health']['get'] ?? null;
        $this->assertIsArray($healthGet);
        $this->assertArrayHasKey('responses', $healthGet);
        $this->assertArrayHasKey('200', $healthGet['responses']);
        $this->assertArrayHasKey('content', $healthGet['responses']['200']);
    }
}
