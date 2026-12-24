<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DashboardDailyRollup;
use App\Models\Finance\Payment;
use App\Services\Dashboard\DashboardFinancialRollupService;
use Tests\TestCase;

class DashboardRollupTest extends TestCase
{
    public function test_scheduled_rebuild_stores_the_day_totals(): void
    {
        Payment::withoutEvents(fn () => Payment::query()->forceCreate([
            'payment_number' => 'PAY-T1', 'client_name' => 'ع', 'amount' => 150, 'status' => 'completed', 'payment_method' => 'cash', 'payment_date' => now()->toDateString(),
        ]));

        app(DashboardFinancialRollupService::class)->rebuild();
        app(DashboardFinancialRollupService::class)->rebuild();

        $this->assertEquals(150, DashboardDailyRollup::query()->sole()->payments_completed_sum);
    }
}
