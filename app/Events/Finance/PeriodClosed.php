<?php

namespace App\Events\Finance;

use App\Models\Finance\FiscalPeriod;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PeriodClosed
{
    use Dispatchable, SerializesModels;

    public FiscalPeriod $period;

    /**
     * Create a new event instance.
     */
    public function __construct(FiscalPeriod $period)
    {
        $this->period = $period;
    }
}
