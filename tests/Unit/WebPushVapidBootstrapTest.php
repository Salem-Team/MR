<?php

namespace Tests\Unit;

use App\Support\WebPush\WebPushVapidBootstrap;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WebPushVapidBootstrapTest extends TestCase
{
    protected function tearDown(): void
    {
        $p = WebPushVapidBootstrap::storagePath();
        if (File::exists($p)) {
            File::delete($p);
        }
        parent::tearDown();
    }

    public function test_merge_loads_keys_from_storage_file_when_config_public_empty(): void
    {
        config([
            'webpush.vapid.public_key' => '',
            'webpush.vapid.private_key' => '',
            'webpush.vapid.subject' => null,
        ]);

        $path = WebPushVapidBootstrap::storagePath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'public_key' => 'unit_test_pub',
            'private_key' => 'unit_test_priv',
            'subject' => 'mailto:unit@test.example',
        ], JSON_THROW_ON_ERROR));

        WebPushVapidBootstrap::mergeStorageKeysIfEnvEmpty();

        $this->assertSame('unit_test_pub', config('webpush.vapid.public_key'));
        $this->assertSame('unit_test_priv', config('webpush.vapid.private_key'));
        $this->assertSame('mailto:unit@test.example', config('webpush.vapid.subject'));
    }

    public function test_merge_skips_when_public_key_already_set(): void
    {
        config(['webpush.vapid.public_key' => 'from_env']);

        $path = WebPushVapidBootstrap::storagePath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'public_key' => 'file_pub',
            'private_key' => 'file_priv',
        ], JSON_THROW_ON_ERROR));

        WebPushVapidBootstrap::mergeStorageKeysIfEnvEmpty();

        $this->assertSame('from_env', config('webpush.vapid.public_key'));
    }
}
