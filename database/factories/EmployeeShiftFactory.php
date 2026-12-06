<?php

namespace Database\Factories;

use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class EmployeeShiftFactory extends Factory
{
    protected $model = EmployeeShift::class;

    public function definition(): array
    {
        $effectiveFrom = $this->faker->dateTimeBetween('-1 year', 'now');
        $effectiveTo = $this->faker->optional(0.3)->dateTimeBetween($effectiveFrom, '+1 year');

        return [
            'user_id' => User::factory(),
            'shift_id' => Shift::factory(),
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
            'is_active' => $this->faker->boolean(80), // 80% chance of being active
        ];
    }

    /**
     * Create an active employee shift
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'effective_to' => null, // No end date for active shifts
        ]);
    }

    /**
     * Create an inactive employee shift
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'effective_to' => $this->faker->dateTimeBetween('-1 month', 'now'),
        ]);
    }

    /**
     * Create a current employee shift (effective today)
     */
    public function current(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'effective_from' => $this->faker->dateTimeBetween('-6 months', 'now'),
            'effective_to' => null,
        ]);
    }

    /**
     * Create a future employee shift
     */
    public function future(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'effective_from' => $this->faker->dateTimeBetween('+1 day', '+1 month'),
            'effective_to' => null,
        ]);
    }

    /**
     * Create an expired employee shift
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'effective_from' => $this->faker->dateTimeBetween('-1 year', '-1 month'),
            'effective_to' => $this->faker->dateTimeBetween('-1 month', '-1 day'),
        ]);
    }
}
