<?php

namespace App\Console\Commands;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Console\Command;

class InitializeLeaveBalances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'leave:initialize-balances {--user_id=} {--year=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Initialize leave balances for users';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $userId = $this->option('user_id');
        $year = $this->option('year') ?? now()->year;

        $this->info("Initializing leave balances for year {$year}...");

        // Get users to initialize
        $users = $userId
            ? User::where('id', $userId)->get()
            : User::where('status', 'active')->get();

        if ($users->isEmpty()) {
            $this->error('No users found!');

            return 1;
        }

        // Get active leave types
        $leaveTypes = LeaveType::where('is_active', true)->get();

        if ($leaveTypes->isEmpty()) {
            $this->error('No active leave types found!');

            return 1;
        }

        $this->info("Found {$users->count()} users and {$leaveTypes->count()} leave types");

        $progressBar = $this->output->createProgressBar($users->count() * $leaveTypes->count());
        $progressBar->start();

        $initialized = 0;
        $skipped = 0;

        foreach ($users as $user) {
            foreach ($leaveTypes as $leaveType) {
                // Check if balance already exists
                $existing = LeaveBalance::where('user_id', $user->id)
                    ->where('leave_type_id', $leaveType->id)
                    ->where('year', $year)
                    ->first();

                if ($existing) {
                    $skipped++;
                } else {
                    LeaveBalance::create([
                        'user_id' => $user->id,
                        'leave_type_id' => $leaveType->id,
                        'year' => $year,
                        'total' => $leaveType->max_days_per_year ?? 0,
                        'used' => 0,
                        'remaining' => $leaveType->max_days_per_year ?? 0,
                    ]);
                    $initialized++;
                }

                $progressBar->advance();
            }
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info("✓ Initialized {$initialized} leave balances");
        if ($skipped > 0) {
            $this->warn("⚠ Skipped {$skipped} existing balances");
        }

        return 0;
    }
}
