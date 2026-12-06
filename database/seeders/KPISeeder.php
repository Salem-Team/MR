<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\KPI;
use App\Models\KPIMeasurement;
use App\Models\KPIPeriod;
use App\Models\KPITask;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class KPISeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $departments = Department::active()->get();
        $users = User::where('role', '!=', 'client')->get();

        if ($departments->isEmpty()) {
            $this->command->warn('لا توجد أقسام نشطة. سيتم إنشاء KPIs بدون أقسام.');
        }

        // KPI 1: نسبة إتمام المهام (ملفات/مهام محاسبية)
        $workDepartment = $departments->firstWhere('name', 'like', '%محاسب%') ?? $departments->first();

        $kpi1 = KPI::create([
            'name' => 'نسبة إتمام المهام',
            'description' => 'نسبة المهام المكتملة من إجمالي المهام (ملفات مراجعة، إقرارات، قوائم)',
            'department_id' => $workDepartment?->id,
            'calculation_type' => 'dynamic',
            'calculation_rule' => [
                'type' => 'task_completion_percentage',
                'status_filter' => ['todo', 'in_progress', 'review', 'completed'],
            ],
            'target_value' => 90,
            'unit' => 'percentage',
            'is_active' => true,
            'created_by' => $users->first()?->id,
        ]);

        // Create periods for KPI 1 (12 months for current year)
        $currentYear = now()->year;
        for ($i = 1; $i <= 12; $i++) {
            $startDate = Carbon::create($currentYear, $i, 1);
            $endDate = $startDate->copy()->endOfMonth();

            KPIPeriod::create([
                'kpi_id' => $kpi1->id,
                'name' => $startDate->locale('ar')->monthName,
                'period_type' => 'month',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'target_value' => 90,
                'order' => $i - 1,
            ]);
        }

        // Snapshot measurements from real dynamic calculation (no random demo values)
        for ($i = 1; $i <= 3; $i++) {
            $period = $kpi1->periods()->where('order', $i - 1)->first();
            if ($period) {
                $actualValue = $kpi1->calculateDynamicValue($period->start_date, $period->end_date);
                KPIMeasurement::create([
                    'kpi_id' => $kpi1->id,
                    'kpi_period_id' => $period->id,
                    'measured_value' => $actualValue,
                    'measured_at' => $period->start_date->copy()->addDays(10),
                    'calculation_method' => 'auto',
                    'created_by' => $users->first()?->id,
                ]);
            }
        }

        // KPI 2: عدد المهام المكتملة (قسم المراجعة أو المحاسبة)
        $marketingDepartment = $departments->firstWhere('name', 'like', '%مراجعة%')
            ?? $departments->firstWhere('name', 'like', '%محاسب%')
            ?? $departments->skip(1)->first();

        $kpi2 = KPI::create([
            'name' => 'عدد المهام المكتملة',
            'description' => 'إجمالي عدد المهام المكتملة شهرياً',
            'department_id' => $marketingDepartment?->id,
            'calculation_type' => 'dynamic',
            'calculation_rule' => [
                'type' => 'task_count',
                'status_filter' => ['completed'],
            ],
            'target_value' => 50,
            'unit' => 'number',
            'is_active' => true,
            'created_by' => $users->first()?->id,
        ]);

        // Create quarterly periods for KPI 2
        for ($i = 0; $i < 4; $i++) {
            $quarterStartMonth = ($i * 3) + 1;
            $startDate = Carbon::create($currentYear, $quarterStartMonth, 1);
            $endDate = $startDate->copy()->addMonths(2)->endOfMonth();

            KPIPeriod::create([
                'kpi_id' => $kpi2->id,
                'name' => 'ربع '.($i + 1),
                'period_type' => 'quarter',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'target_value' => 150, // 50 tasks per month * 3 months
                'order' => $i,
            ]);
        }

        // KPI 3: Manual KPI example
        $kpi3 = KPI::create([
            'name' => 'مؤشر أداء مخصص',
            'description' => 'مؤشر يدوي يمكن تعديله يدوياً',
            'department_id' => $departments->skip(2)->first()?->id,
            'calculation_type' => 'manual',
            'calculation_rule' => null,
            'target_value' => 100,
            'unit' => 'number',
            'is_active' => true,
            'created_by' => $users->first()?->id,
        ]);

        // Create some manual tasks for KPI 3
        $sampleTasks = [
            'إعداد تقرير شهري',
            'مراجعة الأداء',
            'تحليل البيانات',
            'تقديم عرض تقديمي',
        ];

        foreach ($sampleTasks as $index => $taskName) {
            KPITask::create([
                'kpi_id' => $kpi3->id,
                'task_name' => $taskName,
                'is_completed' => $index < 2, // First 2 completed
                'completed_at' => $index < 2 ? now()->subDays($index + 5) : null,
                'created_by' => $users->first()?->id,
            ]);
        }

        // Manual KPI: deterministic sample measurements (explicit values, not random)
        $manualValues = [82, 95, 100, 88, 91];
        foreach ($manualValues as $i => $value) {
            KPIMeasurement::create([
                'kpi_id' => $kpi3->id,
                'measured_value' => $value,
                'measured_at' => now()->subDays($i * 7),
                'calculation_method' => 'manual',
                'notes' => 'قياس يدوي',
                'created_by' => $users->first()?->id,
            ]);
        }

        // KPI 4: نسبة إتمام المهام لإدارة أخرى
        if ($departments->count() > 1) {
            $anotherDept = $departments->skip(1)->first();

            $kpi4 = KPI::create([
                'name' => 'نسبة إتمام المهام - '.$anotherDept->name,
                'description' => 'نسبة المهام المكتملة لإدارة '.$anotherDept->name,
                'department_id' => $anotherDept->id,
                'calculation_type' => 'dynamic',
                'calculation_rule' => [
                    'type' => 'task_completion_percentage',
                    'status_filter' => ['todo', 'in_progress', 'review', 'completed'],
                ],
                'target_value' => 85,
                'unit' => 'percentage',
                'is_active' => true,
                'created_by' => $users->first()?->id,
            ]);

            // Create monthly periods
            for ($i = 1; $i <= 6; $i++) {
                $startDate = Carbon::create($currentYear, $i, 1);
                $endDate = $startDate->copy()->endOfMonth();

                KPIPeriod::create([
                    'kpi_id' => $kpi4->id,
                    'name' => $startDate->locale('ar')->monthName,
                    'period_type' => 'month',
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'target_value' => 85,
                    'order' => $i - 1,
                ]);
            }
        }

        $this->command->info('تم إنشاء '.KPI::count().' مؤشر أداء بنجاح');
    }
}
