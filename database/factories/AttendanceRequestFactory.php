<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceRequestFactory extends Factory
{
    protected $model = AttendanceRequest::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'attendance_id' => Attendance::factory(),
            'date' => $this->faker->date(),
            'requested_check_in' => $this->faker->optional()->time(),
            'requested_check_out' => $this->faker->optional()->time(),
            'reason' => $this->faker->sentence,
            'request_type' => $this->faker->randomElement(['check_in_correction', 'check_out_correction', 'missing_attendance']),
            'status' => $this->faker->randomElement(['pending', 'approved', 'rejected']),
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => null,
        ];
    }
}
