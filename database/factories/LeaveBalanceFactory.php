<?php

namespace Database\Factories;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class LeaveBalanceFactory extends Factory
{
    protected $model = LeaveBalance::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'leave_type_id' => LeaveType::factory(),
            'year' => now()->year,
            'total_allocated' => $this->faker->numberBetween(15, 30),
            'used' => $this->faker->numberBetween(0, 10),
            'remaining' => $this->faker->numberBetween(5, 25),
            'carried_forward' => $this->faker->numberBetween(0, 5),
        ];
    }
}
