<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Used only by queue:verify-async to confirm jobs are pushed to queue (not run in request).
 * When processed by a worker, it sets a cache key so you can confirm async processing.
 */
class QueueVerifyTestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $token
    ) {}

    public function handle(): void
    {
        Cache::put('queue_verify_async_'.$this->token, true, 60);
    }
}
