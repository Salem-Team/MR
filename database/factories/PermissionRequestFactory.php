<?php

namespace Database\Factories;

use App\Models\PermissionRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PermissionRequestFactory extends Factory
{
    protected $model = PermissionRequest::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => $this->faker->randomElement(['early_leave', 'late_arrival', 'work_from_home', 'overtime', 'other']),
            'title' => $this->faker->sentence(3),
            'description' => $this->faker->sentence,
            'start_date' => $this->faker->date(),
            'end_date' => $this->faker->optional()->date(),
            'start_time' => $this->faker->optional()->time(),
            'end_time' => $this->faker->optional()->time(),
            'status' => $this->faker->randomElement(['pending', 'approved', 'rejected']),
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => null,
            'admin_notes' => $this->faker->optional()->sentence,
            'attachment' => null,
        ];
    }
}
