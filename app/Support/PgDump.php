<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class PgDump
{
    /** يعيد نص الخطأ، أو null عند النجاح. كلمة المرور عبر البيئة حتى لا تظهر في قائمة العمليات. */
    public static function run(array $connection, string $path, bool $gzip = false): ?string
    {
        File::ensureDirectoryExists(dirname($path));
        $process = new Process([
            'pg_dump', '--no-owner', '--no-privileges', '--no-password',
            '-h', (string) $connection['host'], '-p', (string) $connection['port'], '-U', (string) $connection['username'],
            ...($gzip ? ['--compress=6'] : []),
            '-f', $path, (string) $connection['database'],
        ], null, ['PGPASSWORD' => (string) $connection['password'], 'PGSSLMODE' => (string) ($connection['sslmode'] ?? 'prefer')], null, 600);
        $process->run();

        if ($process->isSuccessful() && is_file($path) && filesize($path) > 0) {
            return null;
        }
        File::delete($path); // ملف ناقص قد يُحسب نسخة سليمة

        return trim($process->getErrorOutput()) ?: 'pg_dump failed';
    }
}
