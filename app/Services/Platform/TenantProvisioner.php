<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Platform\PlatformTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;

class TenantProvisioner
{
    public function databaseName(string $slug): string
    {
        $name = config('platform.tenant_database_prefix').str_replace('-', '_', $slug);

        return config('database.connections.platform.driver') === 'sqlite' ? $name.'.sqlite' : $name;
    }

    /** Creating the schema takes ~20s: answer the operator first, the list polls until it is done. */
    public function startAfterResponse(PlatformTenant $tenant): void
    {
        dispatch(fn () => app(self::class)->provision($tenant))->afterResponse();
    }

    /** Safe to repeat after a failure: every step is idempotent. */
    public function provision(PlatformTenant $tenant): bool
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        $tenant->touch();

        try {
            $this->createDatabase($tenant->database);
            $this->artisan($tenant, ['migrate', '--force']);
            $this->artisan($tenant, ['tenants:setup']);
            $tenant->update(['status' => 'active', 'error' => null, 'owner_password' => null]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Tenant provisioning failed', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);
            $tenant->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 1000)]);

            return false;
        }
    }

    /**
     * A child process per tenant, so nothing resolved for one company can leak into another.
     *
     * @param  list<string>  $command
     */
    public function artisan(PlatformTenant $tenant, array $command, int $timeout = 600): string
    {
        return Process::path(base_path())
            ->env(['PLATFORM_TENANT' => $tenant->slug])
            ->timeout($timeout)
            ->run([$this->php(), 'artisan', ...$command, '--no-interaction'])
            ->throw()
            ->output();
    }

    public function php(): string
    {
        return config('platform.php_binary') ?: ((new PhpExecutableFinder)->find(false) ?: 'php');
    }

    /** Through `central`, which exists before the registry database does. */
    public function createDatabase(string $name): void
    {
        $connection = DB::connection('central');
        if ($connection->getDriverName() === 'sqlite') {
            File::ensureDirectoryExists(dirname($name));
            touch($name);

            return;
        }
        if ($connection->getDriverName() === 'pgsql') {
            if (! $connection->selectOne('SELECT 1 FROM pg_database WHERE datname = ?', [$name])) {
                $connection->statement('CREATE DATABASE "'.str_replace('"', '', $name).'" ENCODING \'UTF8\'');
            }

            return;
        }
        $connection->statement(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET %s COLLATE %s',
            str_replace('`', '', $name),
            $connection->getConfig('charset') ?: 'utf8mb4',
            $connection->getConfig('collation') ?: 'utf8mb4_unicode_ci'
        ));
    }
}
