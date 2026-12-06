<?php

namespace Database\Factories;

use App\Models\ShortLeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ShortLeaveRequest>
 */
class ShortLeaveRequestFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = ShortLeaveRequest::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = $this->faker->randomElement(['half_day', 'early_leave', 'late_arrival', 'other']);
        $date = $this->faker->dateTimeBetween('now', '+30 days');

        // Generate times based on type
        $startTime = null;
        $endTime = null;
        $durationMinutes = null;

        switch ($type) {
            case 'half_day':
                $startTime = $this->faker->randomElement(['08:00', '13:00']);
                $endTime = $startTime === '08:00' ? '12:00' : '17:00';
                $durationMinutes = 240; // 4 hours
                break;
            case 'early_leave':
                $startTime = $this->faker->time('H:i', '15:00');
                $endTime = '17:00';
                $durationMinutes = $this->faker->numberBetween(60, 180);
                break;
            case 'late_arrival':
                $startTime = '08:00';
                $endTime = $this->faker->time('H:i', '10:00');
                $durationMinutes = $this->faker->numberBetween(30, 120);
                break;
            default:
                $durationMinutes = $this->faker->numberBetween(30, 480);
                break;
        }

        return [
            'user_id' => User::factory(),
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $durationMinutes,
            'type' => $type,
            'reason' => $this->faker->paragraph(2),
            'status' => $this->faker->randomElement([
                'pending_hr_review',
                'pending_admin_review',
                'approved',
                'rejected',
            ]),
            'hr_notes' => $this->faker->optional(0.3)->sentence(),
            'admin_notes' => $this->faker->optional(0.2)->sentence(),
            'rejection_reason' => $this->faker->optional(0.1)->sentence(),
        ];
    }

    /**
     * Indicate that the request is pending HR review.
     */
    public function pendingHRReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending_hr_review',
            'hr_reviewed_by' => null,
            'hr_reviewed_at' => null,
            'admin_reviewed_by' => null,
            'admin_reviewed_at' => null,
        ]);
    }

    /**
     * Indicate that the request is pending admin review.
     */
    public function pendingAdminReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending_admin_review',
            'hr_reviewed_by' => User::factory(),
            'hr_reviewed_at' => $this->faker->dateTimeBetween('-7 days', 'now'),
            'admin_reviewed_by' => null,
            'admin_reviewed_at' => null,
        ]);
    }

    /**
     * Indicate that the request is approved.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'approved',
            'hr_reviewed_by' => User::factory(),
            'hr_reviewed_at' => $this->faker->dateTimeBetween('-7 days', '-3 days'),
            'admin_reviewed_by' => User::factory(),
            'admin_reviewed_at' => $this->faker->dateTimeBetween('-3 days', 'now'),
        ]);
    }

    /**
     * Indicate that the request is rejected.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'rejected',
            'rejection_reason' => $this->faker->sentence(),
            'hr_reviewed_by' => $this->faker->optional(0.7)->randomElement([User::factory()]),
            'hr_reviewed_at' => $this->faker->optional(0.7)->dateTimeBetween('-7 days', 'now'),
            'admin_reviewed_by' => $this->faker->optional(0.3)->randomElement([User::factory()]),
            'admin_reviewed_at' => $this->faker->optional(0.3)->dateTimeBetween('-3 days', 'now'),
        ]);
    }

    /**
     * Indicate that the request is for today.
     */
    public function today(): static
    {
        return $this->state(fn (array $attributes) => [
            'date' => now()->toDateString(),
        ]);
    }

    /**
     * Indicate that the request has an attachment.
     */
    public function withAttachment(): static
    {
        return $this->state(fn (array $attributes) => [
            'attachment' => 'short-leave-attachments/'.$this->faker->uuid().'.pdf',
        ]);
    }
}
