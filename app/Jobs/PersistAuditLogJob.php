<?php

namespace App\Jobs;

use App\Models\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Persists audit rows off the request thread when AUDIT_LOG_ASYNC=true.
 */
class PersistAuditLogJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<string, mixed> */
    public function __construct(public array $attributes) {}

    public function handle(): void
    {
        AuditLog::create($this->attributes);
    }
}
