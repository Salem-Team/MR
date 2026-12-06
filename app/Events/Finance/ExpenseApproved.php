<?php

namespace App\Events\Finance;

use App\Models\Finance\Expense;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ExpenseApproved
{
    use Dispatchable, SerializesModels;

    public Expense $expense;

    /**
     * Create a new event instance.
     */
    public function __construct(Expense $expense)
    {
        $this->expense = $expense;
    }
}
