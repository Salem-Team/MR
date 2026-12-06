<?php

namespace Tests\Unit\Support;

use App\Support\Queue\ExportHeavyJobConnection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExportHeavyJobConnectionTest extends TestCase
{
    #[Test]
    public function explicit_background_connection_is_used(): void
    {
        config(['export.heavy_job_connection' => 'background']);

        $this->assertSame('background', ExportHeavyJobConnection::forDispatchAfterResponse());
    }

    #[Test]
    public function when_unset_returns_null(): void
    {
        config(['export.heavy_job_connection' => null]);

        $this->assertNull(ExportHeavyJobConnection::forDispatchAfterResponse());
    }

    #[Test]
    public function explicit_false_string_disables(): void
    {
        config(['export.heavy_job_connection' => 'false']);

        $this->assertNull(ExportHeavyJobConnection::forDispatchAfterResponse());
    }
}
