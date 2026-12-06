<?php

namespace Tests\Unit;

use App\Jobs\PersistAuditLogJob;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PersistAuditLogJobTest extends TestCase
{
    #[Test]
    public function audit_async_dispatches_job(): void
    {
        Queue::fake();
        config(['audit.async' => true]);

        \App\Services\AuditService::log('role', 1, 'created', null, ['x' => 1], 'desc', 1);

        Queue::assertPushed(PersistAuditLogJob::class, function (PersistAuditLogJob $job) {
            return $job->attributes['model_type'] === 'role'
                && $job->attributes['action'] === 'created';
        });
    }
}
