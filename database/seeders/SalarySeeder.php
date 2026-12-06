<?php

namespace Database\Seeders;

use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SalarySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('💰 Seeding Salaries...');

        // Get all active employees
        $employees = User::where('status', 'active')
            ->whereIn('role', ['employee', 'staff', 'admin'])
            ->whereNotNull('salary')
            ->get();

        if ($employees->isEmpty()) {
            $this->command->warn('⚠️  No employees found with salary. Creating salaries for existing users...');

            // Update some users with salaries if they don't have one
            $users = User::where('status', 'active')
                ->whereIn('role', ['employee', 'staff', 'admin'])
                ->limit(10)
                ->get();

            foreach ($users as $user) {
                if (! $user->salary) {
                    $user->update([
                        'salary' => rand(5000, 15000), // Random salary between 5000-15000
                    ]);
                }
            }

            $employees = User::where('status', 'active')
                ->whereIn('role', ['employee', 'staff', 'admin'])
                ->whereNotNull('salary')
                ->get();
        }

        if ($employees->isEmpty()) {
            $this->command->error('❌ No employees found. Please seed users first.');

            return;
        }

        $currentYear = now()->year;
        $currentMonth = now()->month;

        // Create salaries for the last 3 months and current month
        $monthsToSeed = [];
        for ($i = 3; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $monthsToSeed[] = [
                'year' => $date->year,
                'month' => $date->month,
            ];
        }

        $createdCount = 0;
        $skippedCount = 0;

        foreach ($employees as $employee) {
            foreach ($monthsToSeed as $period) {
                // Check if salary already exists
                $existing = Salary::where('user_id', $employee->id)
                    ->where('year', $period['year'])
                    ->where('month', $period['month'])
                    ->first();

                if ($existing) {
                    $skippedCount++;

                    continue;
                }

                // Base salary from user
                $baseSalary = $employee->salary ?? rand(5000, 15000);

                // Random bonuses (0-2000)
                $bonuses = rand(0, 1) ? rand(500, 2000) : 0;

                // Random overtime (0-1500)
                $overtime = rand(0, 1) ? rand(200, 1500) : 0;

                // Random deductions (0-1000)
                $deductions = rand(0, 1) ? rand(100, 1000) : 0;

                // Create breakdown items
                $breakdown = [];

                // Add some income items
                $incomeItems = [
                    ['key' => 'بدل سكن', 'value' => rand(1000, 3000), 'type' => 'income'],
                    ['key' => 'بدل مواصلات', 'value' => rand(200, 500), 'type' => 'income'],
                    ['key' => 'بدل طعام', 'value' => rand(300, 600), 'type' => 'income'],
                ];

                // Randomly add 1-2 income items
                $incomeCount = rand(1, 2);
                $breakdown = array_merge($breakdown, array_slice($incomeItems, 0, $incomeCount));

                // Add some deduction items
                $deductionItems = [
                    ['key' => 'خصم تأمين', 'value' => rand(200, 500), 'type' => 'deduction'],
                    ['key' => 'خصم قرض', 'value' => rand(300, 800), 'type' => 'deduction'],
                    ['key' => 'خصم تأخير', 'value' => rand(50, 200), 'type' => 'deduction'],
                ];

                // Randomly add 0-1 deduction items
                if (rand(0, 1)) {
                    $deductionCount = rand(0, 1);
                    $breakdown = array_merge($breakdown, array_slice($deductionItems, 0, $deductionCount));
                }

                // Calculate breakdown totals
                $breakdownIncome = collect($breakdown)
                    ->where('type', 'income')
                    ->sum('value');

                $breakdownDeductions = collect($breakdown)
                    ->where('type', 'deduction')
                    ->sum('value');

                // Calculate net salary
                $netSalary = $baseSalary + $bonuses + $overtime + $breakdownIncome - $deductions - $breakdownDeductions;

                // Determine status (80% paid, 15% pending, 5% cancelled for past months)
                $isPastMonth = $period['year'] < $currentYear ||
                              ($period['year'] == $currentYear && $period['month'] < $currentMonth);

                $status = 'pending';
                if ($isPastMonth) {
                    $rand = rand(1, 100);
                    if ($rand <= 80) {
                        $status = 'paid';
                    } elseif ($rand <= 95) {
                        $status = 'pending';
                    } else {
                        $status = 'cancelled';
                    }
                }

                // Create salary
                $salary = Salary::create([
                    'user_id' => $employee->id,
                    'year' => $period['year'],
                    'month' => $period['month'],
                    'base_salary' => $baseSalary,
                    'bonuses' => $bonuses,
                    'deductions' => $deductions,
                    'overtime' => $overtime,
                    'net_salary' => $netSalary,
                    'status' => $status,
                    'payment_date' => $status === 'paid' ? Carbon::create($period['year'], $period['month'], rand(1, 28)) : null,
                    'notes' => rand(0, 1) ? 'راتب '.$this->getMonthName($period['month']).' '.$period['year'] : null,
                    'breakdown' => ! empty($breakdown) ? $breakdown : null,
                    'processed_by' => User::where('role', 'admin')->first()?->id,
                ]);

                $createdCount++;
            }
        }

        $this->command->info("✅ Created {$createdCount} salary records");
        if ($skippedCount > 0) {
            $this->command->info("⚠️  Skipped {$skippedCount} existing salary records");
        }
        $this->command->newLine();
    }

    /**
     * Get Arabic month name
     */
    private function getMonthName(int $month): string
    {
        $months = [
            1 => 'يناير',
            2 => 'فبراير',
            3 => 'مارس',
            4 => 'أبريل',
            5 => 'مايو',
            6 => 'يونيو',
            7 => 'يوليو',
            8 => 'أغسطس',
            9 => 'سبتمبر',
            10 => 'أكتوبر',
            11 => 'نوفمبر',
            12 => 'ديسمبر',
        ];

        return $months[$month] ?? $month;
    }
}
