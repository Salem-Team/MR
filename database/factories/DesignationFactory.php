<?php

namespace Database\Factories;

use App\Models\Designation;
use Illuminate\Database\Eloquent\Factories\Factory;

class DesignationFactory extends Factory
{
    protected $model = Designation::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->jobTitle,
            'name_ar' => $this->faker->jobTitle,
            'description' => $this->faker->sentence,
            'level' => $this->faker->randomElement(['junior', 'mid', 'senior', 'lead']),
            'parent_id' => null,
            'employee_count' => 0,
            'responsibilities' => [$this->faker->sentence, $this->faker->sentence],
            'requirements' => [$this->faker->sentence, $this->faker->sentence],
            'min_salary' => $this->faker->numberBetween(30000, 50000),
            'max_salary' => $this->faker->numberBetween(60000, 100000),
            'is_active' => true,
        ];
    }
}
