<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature test: notification artisan commands run without error (empty DB).
 */
class NotificationCommandTest extends TestCase
{
    #[Test]
    public function task_deadlines_dry_run_exits_successfully(): void
    {
        $this->artisan('notifications:task-deadlines', ['--dry-run' => true])
            ->assertSuccessful();
    }

    #[Test]
    public function task_deadlines_with_hours_option_exits_successfully(): void
    {
        $this->artisan('notifications:task-deadlines', ['--hours' => 24, '--dry-run' => true])
            ->assertSuccessful();
    }

    #[Test]
    public function overdue_invoices_exits_successfully(): void
    {
        $this->artisan('notifications:overdue-invoices')
            ->assertSuccessful();
    }
}
