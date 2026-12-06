<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

class LeaveTypeFactory extends Factory
{
    protected $model = LeaveType::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement(['Annual Leave', 'Sick Leave', 'Maternity Leave', 'Emergency Leave']),
            'name_ar' => $this->faker->randomElement(['إجازة سنوية', 'إجازة مرضية', 'إجازة أمومة', 'إجازة طارئة']),
            'description' => $this->faker->sentence,
            'max_days_per_year' => $this->faker->numberBetween(10, 30),
            'is_paid' => $this->faker->boolean(80),
            'requires_approval' => $this->faker->boolean(90),
            'is_carry_forward' => $this->faker->boolean(50),
            'color' => $this->faker->hexColor,
            'is_active' => true,
        ];
    }
}
