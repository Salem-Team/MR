<?php

namespace App\Console\Commands;

use Database\Seeders\HrMockEmployeesSeeder;
use Illuminate\Console\Command;

class SeedHrMockEmployeesCommand extends Command
{
    protected $signature = 'hr:seed-mock-employees';

    protected $description = 'إدراج/تحديث موظفين تجريبيين لاختبار صفحة الموارد البشرية';

    public function handle(): int
    {
        $this->call(HrMockEmployeesSeeder::class);

        return self::SUCCESS;
    }
}
