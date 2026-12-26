<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_expense_number_is_not_reused(): void
    {
        $this->actingAs(User::factory()->create());
        $new = fn () => Expense::create(['description' => 'x', 'category' => 'other', 'amount' => 10, 'status' => 'draft']);

        $new();
        $new()->delete();

        $this->assertSame('EXP-'.now()->year.'-0003', $new()->expense_number);
    }
}
