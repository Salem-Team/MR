<?php

namespace Database\Factories;

use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    public function definition(): array
    {
        $startTime = $this->faker->time('H:i:s');
        $endTime = $this->faker->time('H:i:s');

        // Calculate duration
        $start = \Carbon\Carbon::parse($startTime);
        $end = \Carbon\Carbon::parse($endTime);

        // Handle overnight shifts
        if ($end->lessThan($start)) {
            $end->addDay();
        }

        $durationMinutes = (int) round($start->diffInMinutes($end));

        return [
            'name' => $this->faker->randomElement(['Morning Shift', 'Evening Shift', 'Night Shift']),
            'name_ar' => $this->faker->randomElement(['الوردية الصباحية', 'الوردية المسائية', 'الوردية الليلية']),
            'shift_type' => $this->faker->randomElement(['regular', 'night', 'flexible', 'split']),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $durationMinutes,
            'break_start_time' => $this->faker->optional()->time('H:i:s'),
            'break_end_time' => $this->faker->optional()->time('H:i:s'),
            'break_duration_minutes' => $this->faker->numberBetween(30, 60),
            'working_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'color' => $this->faker->hexColor,
            'description' => $this->faker->optional()->sentence,
            'is_active' => true,
        ];
    }
}
