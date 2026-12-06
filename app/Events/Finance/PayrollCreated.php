<?php

namespace App\Events\Finance;

use App\Models\Salary;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PayrollCreated
{
    use Dispatchable, SerializesModels;

    public Salary $salary;

    /**
     * Create a new event instance.
     */
    public function __construct(Salary $salary)
    {
        $this->salary = $salary;
    }
}
