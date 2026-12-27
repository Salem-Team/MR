<?php

namespace Tests\Feature;

use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryRecalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_recalculating_does_not_double_the_advance_or_other_deductions(): void
    {
        $user = User::factory()->create(['salary' => 5000]);
        // withoutEvents: الصرف نفسه يرحّل قيداً يحتاج فترة محاسبية، وليس هو المختبَر
        SalaryAdvanceRequest::withoutEvents(fn () => SalaryAdvanceRequest::forceCreate([
            'user_id' => $user->id, 'amount' => 1000, 'remaining_balance' => 1000,
            'monthly_deduction' => 500, 'status' => 'disbursed', 'reason' => 't',
        ]));
        $service = app(PayrollCalculationService::class);
        $salary = new Salary(['user_id' => $user->id, 'year' => 2026, 'month' => 5, 'status' => 'pending']);
        $service->applyToSalary($salary, $service->calculateForUser($user->id, 2026, 5));
        $salary->save();
        $first = [(float) $salary->deductions, (float) $salary->net_salary];
        $this->assertSame([500.0, 4500.0], $first);

        foreach ([1, 2] as $_) {
            $service->applyToSalary($salary, $service->calculateForUser($user->id, 2026, 5));
            $salary->save();
            $this->assertSame($first, [(float) $salary->fresh()->deductions, (float) $salary->fresh()->net_salary]);
        }
    }
}
