<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company.' Department',
            'code' => $this->faker->unique()->regexify('[A-Z]{3}'),
            'description' => $this->faker->sentence,
            'color' => $this->faker->hexColor,
            'icon' => $this->faker->randomElement(['mdi-account-group', 'mdi-briefcase', 'mdi-cog']),
            'is_active' => true,
        ];
    }
}
