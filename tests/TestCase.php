<?php

namespace Tests;

use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Run migrate:fresh without mocking console so no confirm() triggers Mockery.
     */
    public function refreshDatabase()
    {
        $this->beforeRefreshingDatabase();
        if ($this->usingInMemoryDatabases()) {
            $this->restoreInMemoryDatabase();
        }
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
    }

    /**
     * Override so we run migrate via Kernel::call() with real output (--force), not artisan() mock.
     */
    protected function refreshTestDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            if (! $this->restoreMigratedTemplate()) {
                $this->runMigrateFreshWithForce();
                $this->saveMigratedTemplate();
            }
            $this->app[Kernel::class]->setArtisan(null);
            $this->updateLocalCacheOfInMemoryDatabases();
            RefreshDatabaseState::$migrated = true;
        }
        $this->beginDatabaseTransaction();
    }

    /** نسخة من القاعدة بعد أول migrate في هذه العملية؛ باقي الاختبارات تُنسخ منها بدل إعادة 300+ migration. */
    private static ?string $migratedTemplate = null;

    /** الاختبارات التي تطلب seed أثناء الترحيل تُرحَّل كاملة. */
    private function canUseMigratedTemplate(): bool
    {
        return $this->usingInMemoryDatabases()
            && ! (property_exists($this, 'seeder') && $this->seeder)
            && ! (property_exists($this, 'seed') && $this->seed);
    }

    private function saveMigratedTemplate(): void
    {
        if (self::$migratedTemplate !== null || ! $this->canUseMigratedTemplate()) {
            return;
        }
        $file = str_replace('\\', '/', sys_get_temp_dir()).'/mr-test-template-'.getmypid().'-'.uniqid().'.sqlite';
        $this->app['db']->connection()->getPdo()->exec("VACUUM INTO '".str_replace("'", "''", $file)."'");
        self::$migratedTemplate = $file;
        register_shutdown_function(static fn () => @unlink($file));
    }

    private function restoreMigratedTemplate(): bool
    {
        if (self::$migratedTemplate === null || ! $this->canUseMigratedTemplate()) {
            return false;
        }
        $pdo = $this->app['db']->connection()->getPdo();
        $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec("ATTACH DATABASE '".str_replace("'", "''", self::$migratedTemplate)."' AS tpl");
        $objects = $pdo->query("SELECT type, name, sql FROM tpl.sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY rowid")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $pdo->exec('BEGIN');
        foreach ($objects as $object) {
            if ($object['type'] === 'table') {
                $table = '"'.str_replace('"', '""', $object['name']).'"';
                $pdo->exec($object['sql']);
                $pdo->exec("INSERT INTO main.$table SELECT * FROM tpl.$table");
            }
        }
        foreach ($objects as $object) {
            if ($object['type'] !== 'table') {
                $pdo->exec($object['sql']);
            }
        }
        $pdo->exec('DELETE FROM main.sqlite_sequence');
        $pdo->exec('INSERT INTO main.sqlite_sequence SELECT * FROM tpl.sqlite_sequence');
        $pdo->exec('COMMIT');
        $pdo->exec('DETACH DATABASE tpl');
        $pdo->exec('PRAGMA foreign_keys = '.$foreignKeys);

        return true;
    }

    /**
     * Run migrate:fresh with --force so ConfirmableTrait never asks. Use real output to avoid Mockery.
     */
    protected function runMigrateFreshWithForce(): void
    {
        $params = $this->migrateFreshUsing();
        $input = new ArrayInput($params);
        $buffer = new BufferedOutput;
        $this->app->instance(OutputStyle::class, new OutputStyle($input, $buffer));
        $this->app->make(Kernel::class)->call('migrate:fresh', $params, $buffer);
    }

    /**
     * Run db:seed with --force so SeedCommand never asks for confirmation. Avoids Mockery askQuestion.
     *
     * @param  list<string>|class-string<\Illuminate\Database\Seeder>|string  $class
     * @return $this
     */
    public function seed($class = 'Database\\Seeders\\DatabaseSeeder')
    {
        foreach (Arr::wrap($class) as $seederClass) {
            $params = ['--class' => $seederClass, '--force' => true, '--no-interaction' => true];
            $input = new ArrayInput($params);
            $buffer = new BufferedOutput;
            $this->app->instance(OutputStyle::class, new OutputStyle($input, $buffer));
            $this->app->make(Kernel::class)->call('db:seed', $params, $buffer);
        }

        return $this;
    }

    /**
     * Add --force and --no-interaction so migrate:fresh never asks for confirmation.
     */
    protected function migrateFreshUsing()
    {
        $seeder = property_exists($this, 'seeder') ? $this->seeder : false;
        $base = [
            '--drop-views' => property_exists($this, 'dropViews') ? $this->dropViews : false,
            '--drop-types' => property_exists($this, 'dropTypes') ? $this->dropTypes : false,
            '--force' => true,
            '--no-interaction' => true,
        ];

        return array_merge(
            $base,
            $seeder ? ['--seeder' => $seeder] : ['--seed' => property_exists($this, 'seed') ? $this->seed : false]
        );
    }

    public function createApplication(): Application
    {
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_DATABASE'] = ':memory:';
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';

        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->make(Kernel::class)->bootstrap();

        $compiledViews = $app->storagePath('framework/views');
        if (! is_dir($compiledViews)) {
            @mkdir($compiledViews, 0755, true);
        }

        // فرض بيئة الاختبار بعد تحميل .env (يمنع migrate:fresh من طلب confirm في ConfirmableTrait)
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $app['config']->set('app.env', 'testing');

        // فرض SQLite في الذاكرة والكاش في الذاكرة للاختبارات (تجنب صلاحيات القرص)
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.array.driver', 'array');

        // مسح كاش RefreshDatabase + purge بعد ضبط :memory: — يضمن اتصالًا نظيفًا لكل instance
        // (يُكلف migrate:fresh غالبًا لكل اختبار؛ لا تُحذف دون التحقق من كل الـ Feature tests.)
        RefreshDatabaseState::$inMemoryConnections = [];
        RefreshDatabaseState::$migrated = false;

        $app['db']->purge('sqlite');
        $app['db']->reconnect('sqlite');

        // متغير ثابت يفعّله بعض الاختبارات؛ لا يتسرب للاختبار التالي
        \App\Models\Client::$skipJourneyStart = false;

        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        return $app;
    }

    /**
     * Decode JSON body without PHPUnit failing (full Inertia documents are HTML, not JSON).
     *
     * @return array<string, mixed>|null
     */
    protected function tryDecodeJsonResponse(TestResponse $response): ?array
    {
        $content = $response->getContent();
        if (! is_string($content) || $content === '') {
            return null;
        }
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Parse Inertia XHR JSON payload (wrapped or flat).
     *
     * @param  array<string, mixed>  $decoded
     * @return array{component: ?string, props: array<string, mixed>}
     */
    protected function inertiaPageFromDecodedArray(array $decoded): array
    {
        $page = $decoded['page'] ?? $decoded;
        Assert::assertIsArray($page);
        $props = $page['props'] ?? [];
        Assert::assertIsArray($props);

        return [
            'component' => isset($page['component']) ? (string) $page['component'] : null,
            'props' => $props,
        ];
    }

    /**
     * Parse Inertia partial/XHR JSON (avoids assertInertia when the payload omits keys like encryptHistory).
     *
     * @return array{component: ?string, props: array<string, mixed>}
     */
    protected function inertiaPageFromTestResponse(TestResponse $response): array
    {
        $decoded = $this->tryDecodeJsonResponse($response);
        Assert::assertIsArray($decoded, 'Inertia XHR must return JSON');

        return $this->inertiaPageFromDecodedArray($decoded);
    }

    /**
     * Assert Inertia component + prop paths: uses JSON body for XHR visits, otherwise assertInertia (full document).
     *
     * @param  list<string>  $requiredPropPaths  Dot paths, e.g. "tickets.data", "stats"
     */
    protected function assertInertiaLike(TestResponse $response, string $component, array $requiredPropPaths = []): void
    {
        $decoded = $this->tryDecodeJsonResponse($response);
        $isJsonInertia = is_array($decoded)
            && (
                (isset($decoded['page']['component']) && isset($decoded['page']['props']))
                || (isset($decoded['component']) && isset($decoded['props']))
            );

        if (! $isJsonInertia) {
            $response->assertInertia(function ($page) use ($component, $requiredPropPaths) {
                $page->component($component);
                foreach ($requiredPropPaths as $path) {
                    $page->has($path);
                }
            });

            return;
        }

        $parsed = $this->inertiaPageFromDecodedArray($decoded);
        Assert::assertSame($component, $parsed['component']);
        foreach ($requiredPropPaths as $path) {
            Assert::assertTrue(
                Arr::has($parsed['props'], $path),
                'Missing Inertia prop path: '.$path
            );
        }
    }

    /**
     * Assert a single prop path equals expected (XHR JSON or assertInertia where()).
     */
    /**
     * Fails when an authenticated export/list request unexpectedly sends the browser to Fortify login.
     */
    protected function assertResponseDoesNotRedirectToLogin(TestResponse $response, string $context = ''): void
    {
        $code = $response->getStatusCode();
        if (! in_array($code, [301, 302, 303, 307, 308], true)) {
            return;
        }
        $location = (string) $response->headers->get('Location', '');
        $path = strtolower(rtrim((string) (parse_url($location, PHP_URL_PATH) ?? ''), '/'));
        $isLogin = $path === 'login' || str_ends_with($path, '/login');
        Assert::assertFalse(
            $isLogin,
            ($context !== '' ? '['.$context.'] ' : '').'Unexpected redirect to login: '.$location
        );
    }

    protected function assertInertiaPropPathEquals(TestResponse $response, string $dotPath, mixed $expected): void
    {
        $decoded = $this->tryDecodeJsonResponse($response);
        $isJsonInertia = is_array($decoded)
            && (
                (isset($decoded['page']['component']) && isset($decoded['page']['props']))
                || (isset($decoded['component']) && isset($decoded['props']))
            );

        if (! $isJsonInertia) {
            $response->assertInertia(fn ($page) => $page->where($dotPath, $expected));

            return;
        }

        $parsed = $this->inertiaPageFromDecodedArray($decoded);
        Assert::assertTrue(Arr::has($parsed['props'], $dotPath), 'Missing path: '.$dotPath);
        Assert::assertEquals($expected, Arr::get($parsed['props'], $dotPath));
    }

    /** النقدية لا تنزل تحت الصفر: رصيد افتتاحي يكفي ما يصرفه الاختبار. */
    protected function fundCash(float $amount = 1_000_000): void
    {
        \App\Models\Finance\ChartOfAccount::withoutGlobalScopes()->where('account_code', '1100')->update(['opening_balance' => $amount]);
    }
}
