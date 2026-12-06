<?php

namespace Tests\Feature;

use App\Models\Finance\FiscalPeriod;
use App\Models\ModuleSetting;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FiscalYearStartMonthTest extends TestCase
{
    #[Test]
    public function default_start_month_generates_calendar_year(): void
    {
        FiscalPeriod::createPeriodsForYear(2031);

        $periods = FiscalPeriod::where('fiscal_year', 2031)->orderBy('period_number')->get();
        $this->assertCount(12, $periods);
        $this->assertSame('2031-01-01', $periods[0]->start_date->toDateString());
        $this->assertSame('January 2031', $periods[0]->period_name);
        $this->assertSame(12, $periods[11]->period_number);
        $this->assertSame('2031-12-31', $periods[11]->end_date->toDateString());
    }

    #[Test]
    public function april_start_spans_two_calendar_years(): void
    {
        ModuleSetting::set('accounting.fiscal_year_start_month', 4);
        FiscalPeriod::createPeriodsForYear(2031);

        $periods = FiscalPeriod::where('fiscal_year', 2031)->orderBy('period_number')->get();
        $this->assertCount(12, $periods);
        $this->assertSame('2031-04-01', $periods[0]->start_date->toDateString());
        $this->assertSame('April 2031', $periods[0]->period_name);
        $this->assertSame('2031-12-01', $periods[8]->start_date->toDateString());
        $this->assertSame(9, $periods[8]->period_number);
        $this->assertSame('2032-01-01', $periods[9]->start_date->toDateString());
        $this->assertSame('2032-03-01', $periods[11]->start_date->toDateString());
        $this->assertSame('2032-03-31', $periods[11]->end_date->toDateString());
        $this->assertSame('March 2032', $periods[11]->period_name);
    }
}
