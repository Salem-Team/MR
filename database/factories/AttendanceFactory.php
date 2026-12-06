<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceFactory extends Factory
{
    protected $model = Attendance::class;

    public function definition(): array
    {
        $checkIn = $this->faker->time('H:i:s');
        $checkOut = $this->faker->time('H:i:s');

        return [
            'user_id' => User::factory(),
            'date' => $this->faker->date(),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'total_hours' => $this->faker->numberBetween(6, 10),
            'overtime_minutes' => $this->faker->numberBetween(0, 120),
            'status' => $this->faker->randomElement(['present', 'absent', 'half_day']),
            'is_late' => $this->faker->boolean(20),
            'late_minutes' => $this->faker->numberBetween(0, 60),
            'is_early_leave' => $this->faker->boolean(10),
            'early_leave_minutes' => $this->faker->numberBetween(0, 60),
            'work_from' => $this->faker->randomElement(['office', 'home', 'client_site']),
            'notes' => $this->faker->optional()->sentence,
            'check_in_ip' => $this->faker->ipv4,
            'check_out_ip' => $this->faker->ipv4,
            'check_in_location' => $this->faker->city,
            'check_out_location' => $this->faker->city,
        ];
    }
}
