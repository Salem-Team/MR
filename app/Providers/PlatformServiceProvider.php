<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Platform\PlatformTenant;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Must stay first in bootstrap/providers.php: the tenant has to be chosen before any provider touches the DB, cache or session. */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! Tenancy::enabled()) {
            return;
        }

        $this->registerConnections();
        $this->app->scoped(PlatformSettings::class);

        $this->app->booting(function (): void {
            Model::setConnectionResolver($this->app['db']); // DatabaseServiceProvider does the same, but only in its boot()
            if (! $this->app->runningInConsole()) {
                Tenancy::bootForHost($this->app['request']->getHost());

                return;
            }
            // `PLATFORM_TENANT=acme php artisan …` runs any command inside that tenant
            $slug = getenv('PLATFORM_TENANT');
            if (is_string($slug) && $slug !== '') {
                if (in_array($_SERVER['argv'][1] ?? '', ['config:cache', 'optimize'], true)) {
                    throw new \RuntimeException('Unset PLATFORM_TENANT: caching config inside a tenant would point the whole server at its database.');
                }
                Tenancy::activate(PlatformTenant::query()->where('slug', $slug)->firstOrFail());
            }
        });
    }

    public function boot(): void
    {
        if (! Tenancy::enabled()) {
            return;
        }

        // Before web.php, which has no domain constraint and would otherwise answer on the admin host.
        if (! $this->app->routesAreCached()) {
            Route::middleware('platform')->domain(config('platform.admin_domain'))->group(base_path('routes/platform.php'));
        }

        $this->updateTenantsAfterMigrate();
        Queue::createPayloadUsing(static fn () => Tenancy::current() ? ['platform_tenant' => Tenancy::current()->id] : []);
        Event::listen(JobProcessing::class, static function (JobProcessing $event): void {
            $id = $event->job->payload()['platform_tenant'] ?? null;
            $id === null ? Tenancy::deactivate() : Tenancy::activate(PlatformTenant::query()->findOrFail($id));
        });
    }

    /** Whichever way the server is deployed, `php artisan migrate` there brings every tenant to the same version. */
    private function updateTenantsAfterMigrate(): void
    {
        Event::listen(CommandFinished::class, static function (CommandFinished $event): void {
            if ($event->command !== 'migrate' || $event->exitCode !== 0 || Tenancy::current() !== null
                || $event->input->getParameterOption('--database') !== false || $event->input->hasParameterOption('--pretend')) {
                return;
            }
            try {
                Artisan::call('tenants:update', [], $event->output);
            } catch (\Throwable $e) {
                // The original company's deploy must not stop because of the registry.
                report($e);
                $event->output->writeln('<error>tenants:update failed: '.$e->getMessage().'</error>');
            }
        });
    }

    private function registerConnections(): void
    {
        $default = (string) config('database.default');
        $base = (array) config("database.connections.$default");
        $sqlite = ($base['driver'] ?? '') === 'sqlite';
        $name = (string) $base['database'];

        $registry = config('platform.database') ?: ($sqlite ? database_path('platform.sqlite') : $name.'_platform');
        config([
            'platform.tenant_database_prefix' => config('platform.tenant_database_prefix') ?: ($sqlite ? database_path('tenants').'/' : $name.'_t_'),
            'database.connections.platform' => ['database' => $registry] + $base,
            // Jobs of every tenant land in the original database, where the one worker looks for them.
            'database.connections.central' => $base,
        ]);
        foreach (['queue.connections.database.connection', 'queue.failed.database', 'queue.batching.database'] as $key) {
            config([$key => 'central']);
        }
    }
}
