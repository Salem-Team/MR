<?php

namespace Database\Factories;

use App\Models\RequestApproval;
use App\Models\SalaryAdvanceRequest;
use App\Models\ShortLeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\RequestApproval>
 */
class RequestApprovalFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = RequestApproval::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $approvalLevel = $this->faker->randomElement(['hr', 'admin']);
        $action = $this->faker->randomElement(['approved', 'rejected']);

        return [
            'approvable_type' => $this->faker->randomElement([
                ShortLeaveRequest::class,
                SalaryAdvanceRequest::class,
            ]),
            'approvable_id' => 1, // Will be overridden when creating with specific model
            'approval_level' => $approvalLevel,
            'action' => $action,
            'approved_by' => User::factory(),
            'notes' => $this->faker->optional(0.6)->sentence(),
            'rejection_reason' => $action === 'rejected' ? $this->faker->sentence() : null,
            'approved_at' => $this->faker->dateTimeBetween('-30 days', 'now'),
        ];
    }

    /**
     * Indicate that this is an HR approval.
     */
    public function hrApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_level' => 'hr',
        ]);
    }

    /**
     * Indicate that this is an admin approval.
     */
    public function adminApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_level' => 'admin',
        ]);
    }

    /**
     * Indicate that this is an approved action.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'approved',
            'rejection_reason' => null,
            'notes' => $this->faker->optional(0.4)->sentence(),
        ]);
    }

    /**
     * Indicate that this is a rejected action.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'rejected',
            'rejection_reason' => $this->faker->randomElement([
                'Insufficient documentation provided',
                'Does not meet policy requirements',
                'Budget constraints this period',
                'Previous similar request pending',
                'Amount exceeds allowable limits',
                'Timing not appropriate',
                'Alternative solution recommended',
                'Requires additional approval',
            ]),
            'notes' => $this->faker->optional(0.8)->sentence(),
        ]);
    }

    /**
     * Indicate that this approval is for a short leave request.
     */
    public function forShortLeave(): static
    {
        return $this->state(fn (array $attributes) => [
            'approvable_type' => ShortLeaveRequest::class,
        ]);
    }

    /**
     * Indicate that this approval is for a salary advance request.
     */
    public function forSalaryAdvance(): static
    {
        return $this->state(fn (array $attributes) => [
            'approvable_type' => SalaryAdvanceRequest::class,
        ]);
    }

    /**
     * Indicate that this approval was made recently.
     */
    public function recent(): static
    {
        return $this->state(fn (array $attributes) => [
            'approved_at' => $this->faker->dateTimeBetween('-7 days', 'now'),
        ]);
    }

    /**
     * Indicate that this approval was made a while ago.
     */
    public function old(): static
    {
        return $this->state(fn (array $attributes) => [
            'approved_at' => $this->faker->dateTimeBetween('-90 days', '-30 days'),
        ]);
    }
}
