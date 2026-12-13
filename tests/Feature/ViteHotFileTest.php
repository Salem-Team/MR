<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureViteHotOrBuild;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class ViteHotFileTest extends TestCase
{
    public function test_requests_in_tests_keep_the_dev_server_hot_file(): void
    {
        $hot = public_path('hot');
        $original = is_file($hot) ? file_get_contents($hot) : null;
        file_put_contents($hot, $original ?? 'http://127.0.0.1:5173');

        try {
            (new EnsureViteHotOrBuild)->handle(Request::create('/'), fn () => new Response);

            $this->assertFileExists($hot);
        } finally {
            $original === null ? @unlink($hot) : file_put_contents($hot, $original);
        }
    }
}
