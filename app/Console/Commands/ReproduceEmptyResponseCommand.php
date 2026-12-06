<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * One-off: Reproduce empty response by dispatching requests to common routes.
 * Run: php artisan empty-response:reproduce
 * Then check storage/logs/laravel.log for EMPTY_RESPONSE_SOURCE.
 */
class ReproduceEmptyResponseCommand extends Command
{
    protected $signature = 'empty-response:reproduce';

    protected $description = 'Dispatch requests to /, /ok, /dashboard to detect empty response source';

    public function handle(): int
    {
        $routes = ['/', '/ok', '/login'];
        foreach ($routes as $path) {
            $this->info("Requesting {$path}...");
            try {
                $request = Request::create($path, 'GET');
                $response = app()->handle($request);
                if ($response instanceof Response) {
                    $content = $response->getContent();
                    $len = $content === false || $content === null ? 0 : strlen($content);
                    $status = $response->getStatusCode();
                    if ($len === 0 && $status !== 204) {
                        $this->error("  EMPTY response (status {$status})");
                        Log::channel('single')->error('EMPTY_RESPONSE_SOURCE', [
                            'path' => $path,
                            'status' => $status,
                            'route' => $request->route()?->getName(),
                        ]);
                    } else {
                        $this->line("  OK status={$status} content_length={$len}");
                    }
                } else {
                    $this->warn('  Response type: '.get_debug_type($response));
                }
            } catch (\Throwable $e) {
                $this->error('  Exception: '.$e->getMessage());
                Log::channel('single')->error('ReproduceEmptyResponseCommand exception', [
                    'path' => $path,
                    'message' => $e->getMessage(),
                ]);
            }
        }
        $this->info('Done. Check storage/logs/laravel.log for EMPTY_RESPONSE_SOURCE.');

        return 0;
    }
}
