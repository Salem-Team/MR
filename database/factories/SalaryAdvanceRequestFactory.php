<?php

namespace Database\Factories;

use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SalaryAdvanceRequest>
 */
class SalaryAdvanceRequestFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = SalaryAdvanceRequest::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = $this->faker->randomFloat(2, 500, 10000);
        $repaymentType = $this->faker->randomElement(['single', 'installments']);
        $installmentMonths = $repaymentType === 'installments' ? $this->faker->numberBetween(2, 12) : null;
        $monthlyDeduction = $installmentMonths ? round($amount / $installmentMonths, 2) : null;

        return [
            'user_id' => User::factory(),
            'amount' => $amount,
            'reason' => $this->faker->randomElement([
                'Medical emergency expenses',
                'Home renovation costs',
                'Educational expenses for children',
                'Wedding expenses',
                'Emergency family support',
                'Vehicle repair costs',
                'Debt consolidation',
                'Investment opportunity',
                'Travel expenses for family emergency',
                'Equipment purchase for work',
            ]),
            'repayment_type' => $repaymentType,
            'installment_months' => $installmentMonths,
            'monthly_deduction' => $monthlyDeduction,
            'expected_repayment_date' => $repaymentType === 'single'
                ? $this->faker->dateTimeBetween('+1 month', '+6 months')
                : null,
            'status' => $this->faker->randomElement([
                'pending_hr_review',
                'pending_admin_review',
                'approved',
                'rejected',
                'disbursed',
                'repaid',
            ]),
            'hr_notes' => $this->faker->optional(0.3)->sentence(),
            'admin_notes' => $this->faker->optional(0.2)->sentence(),
            'rejection_reason' => $this->faker->optional(0.1)->sentence(),
            'remaining_balance' => $this->faker->optional(0.2)->randomFloat(2, 0, $amount),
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
            'remaining_balance' => 0,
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
            'remaining_balance' => 0,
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
            'remaining_balance' => $attributes['amount'],
        ]);
    }

    /**
     * Indicate that the request is disbursed.
     */
    public function disbursed(): static
    {
        return $this->state(function (array $attributes) {
            $remainingBalance = $this->faker->randomFloat(2, 0, $attributes['amount']);

            return [
                'status' => 'disbursed',
                'hr_reviewed_by' => User::factory(),
                'hr_reviewed_at' => $this->faker->dateTimeBetween('-30 days', '-10 days'),
                'admin_reviewed_by' => User::factory(),
                'admin_reviewed_at' => $this->faker->dateTimeBetween('-10 days', '-5 days'),
                'disbursement_date' => $this->faker->dateTimeBetween('-5 days', 'now'),
                'remaining_balance' => $remainingBalance,
            ];
        });
    }

    /**
     * Indicate that the request is fully repaid.
     */
    public function repaid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'repaid',
            'hr_reviewed_by' => User::factory(),
            'hr_reviewed_at' => $this->faker->dateTimeBetween('-60 days', '-30 days'),
            'admin_reviewed_by' => User::factory(),
            'admin_reviewed_at' => $this->faker->dateTimeBetween('-30 days', '-25 days'),
            'disbursement_date' => $this->faker->dateTimeBetween('-25 days', '-20 days'),
            'remaining_balance' => 0,
        ]);
    }

    /**
     * Indicate that the request is rejected.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'rejected',
            'rejection_reason' => $this->faker->randomElement([
                'Insufficient employment duration',
                'Previous advance not fully repaid',
                'Amount exceeds policy limits',
                'Insufficient documentation provided',
                'Does not meet emergency criteria',
                'Budget constraints this month',
            ]),
            'hr_reviewed_by' => $this->faker->optional(0.7)->randomElement([User::factory()]),
            'hr_reviewed_at' => $this->faker->optional(0.7)->dateTimeBetween('-7 days', 'now'),
            'admin_reviewed_by' => $this->faker->optional(0.3)->randomElement([User::factory()]),
            'admin_reviewed_at' => $this->faker->optional(0.3)->dateTimeBetween('-3 days', 'now'),
            'remaining_balance' => 0,
        ]);
    }

    /**
     * Indicate that the request is for installment repayment.
     */
    public function installments(): static
    {
        return $this->state(function (array $attributes) {
            $installmentMonths = $this->faker->numberBetween(3, 12);
            $monthlyDeduction = round($attributes['amount'] / $installmentMonths, 2);

            return [
                'repayment_type' => 'installments',
                'installment_months' => $installmentMonths,
                'monthly_deduction' => $monthlyDeduction,
                'expected_repayment_date' => null,
            ];
        });
    }

    /**
     * Indicate that the request is for single repayment.
     */
    public function singlePayment(): static
    {
        return $this->state(fn (array $attributes) => [
            'repayment_type' => 'single',
            'installment_months' => null,
            'monthly_deduction' => null,
            'expected_repayment_date' => $this->faker->dateTimeBetween('+1 month', '+6 months'),
        ]);
    }

    /**
     * Indicate that the request has an attachment.
     */
    public function withAttachment(): static
    {
        return $this->state(fn (array $attributes) => [
            'attachment' => 'salary-advance-attachments/'.$this->faker->uuid().'.pdf',
        ]);
    }

    /**
     * Indicate that the request is for a large amount.
     */
    public function largeAmount(): static
    {
        return $this->state(fn (array $attributes) => [
            'amount' => $this->faker->randomFloat(2, 15000, 50000),
        ]);
    }

    /**
     * Indicate that the request is for a small amount.
     */
    public function smallAmount(): static
    {
        return $this->state(fn (array $attributes) => [
            'amount' => $this->faker->randomFloat(2, 100, 1000),
        ]);
    }
}
