<?php

namespace Database\Factories;

use App\Models\Appreciation;
use App\Models\AwardType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppreciationFactory extends Factory
{
    protected $model = Appreciation::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'award_type_id' => AwardType::factory(),
            'awarded_by' => User::factory(),
            'award_name' => $this->faker->sentence(3),
            'description' => $this->faker->paragraph,
            'value' => $this->faker->numberBetween(100, 1000),
            'award_date' => $this->faker->dateTimeThisMonth,
            'achievement' => $this->faker->sentence,
            'notes' => $this->faker->optional()->sentence,
            'certificate_path' => null,
            'is_public' => $this->faker->boolean(70),
        ];
    }
}
