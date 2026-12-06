<?php

namespace Database\Factories;

use App\Models\AwardType;
use Illuminate\Database\Eloquent\Factories\Factory;

class AwardTypeFactory extends Factory
{
    protected $model = AwardType::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement(['Employee of the Month', 'Excellence Award', 'Innovation Award', 'Team Player']),
            'name_ar' => $this->faker->randomElement(['موظف الشهر', 'جائزة التميز', 'جائزة الابتكار', 'روح الفريق']),
            'description' => $this->faker->sentence,
            'type' => $this->faker->randomElement(['recognition', 'achievement', 'performance']),
            'default_amount' => $this->faker->numberBetween(100, 1000),
            'icon' => $this->faker->randomElement(['mdi-trophy', 'mdi-star', 'mdi-medal']),
            'color' => $this->faker->hexColor,
            'is_active' => true,
        ];
    }
}
