<?php

namespace Tests\Feature\Exports;

use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * رابط التحميل لمرة واحدة يجب أن يعمل بدون جلسة (التوكن في الكاش)، ولا يُوجَّه لصفحة اللوجين.
 */
class ExportDownloadTokenTest extends TestCase
{
    #[Test]
    public function guest_can_download_when_token_is_valid_in_cache(): void
    {
        $token = 'smokeTestTokenForExportDownload12345678901234567890123456789012';
        $path = tempnam(sys_get_temp_dir(), 'exdl_');
        $this->assertNotFalse($path);
        file_put_contents($path, 'csv,ok');

        Cache::put('export_dl_'.$token, [
            'path' => $path,
            'filename' => 'report.csv',
        ], 3600);

        $response = $this->get(route('exports.download', ['token' => $token]));

        $response->assertOk();
        $response->assertDownload('report.csv');
        $this->assertStringContainsString('text/csv', strtolower((string) $response->headers->get('content-type')));
        $this->assertStringContainsString('csv,ok', $response->streamedContent());
        $this->assertFalse(is_file($path), 'temp file should be removed after stream');
    }

    #[Test]
    public function guest_invalid_token_redirects_to_home_not_login(): void
    {
        $response = $this->get(route('exports.download', ['token' => 'notincache0000000000000000000000000000000000000000000000000000']));

        $response->assertRedirect('/');
        $this->assertResponseDoesNotRedirectToLogin($response, 'invalid token');
    }
}
