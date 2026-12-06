<?php

namespace Database\Factories;

use App\Models\EmployeePerformance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class EmployeePerformanceFactory extends Factory
{
    protected $model = EmployeePerformance::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'year' => now()->year,
            'month' => $this->faker->numberBetween(1, 12),
            'performance_score' => $this->faker->randomFloat(2, 60, 100),
            'total_appreciations' => $this->faker->numberBetween(0, 5),
            'attendance_percentage' => $this->faker->numberBetween(80, 100),
            'late_count' => $this->faker->numberBetween(0, 10),
            'leave_days' => $this->faker->numberBetween(0, 5),
            'manager_feedback' => $this->faker->optional()->paragraph,
            'reviewed_by' => null,
        ];
    }
}
