<?php

namespace Database\Factories;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SalaryFactory extends Factory
{
    protected $model = Salary::class;

    public function definition(): array
    {
        $baseSalary = $this->faker->randomFloat(2, 30000, 80000);
        $bonuses = $this->faker->randomFloat(2, 0, 5000);
        $deductions = $this->faker->randomFloat(2, 0, 2000);
        $overtime = $this->faker->randomFloat(2, 0, 3000);

        return [
            'user_id' => User::factory(),
            'year' => now()->year,
            'month' => $this->faker->numberBetween(1, 12),
            'base_salary' => $baseSalary,
            'bonuses' => $bonuses,
            'deductions' => $deductions,
            'overtime' => $overtime,
            'net_salary' => $baseSalary + $bonuses + $overtime - $deductions,
            'status' => $this->faker->randomElement(['pending', 'paid', 'cancelled']),
            'payment_date' => null,
            'notes' => $this->faker->optional()->sentence,
            'processed_by' => null,
        ];
    }
}
