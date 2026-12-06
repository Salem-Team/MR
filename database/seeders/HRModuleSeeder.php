<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Seeder;

class HRModuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create Departments (مكتب محاسبة)
        $departments = [
            ['name' => 'قسم المحاسبة', 'code' => 'ACC', 'description' => 'قسم المحاسبة والقيود', 'color' => '#7367F0', 'is_active' => true],
            ['name' => 'قسم المراجعة', 'code' => 'AUD', 'description' => 'قسم المراجعة والتدقيق', 'color' => '#28C76F', 'is_active' => true],
            ['name' => 'قسم الضرائب', 'code' => 'TAX', 'description' => 'قسم الإقرارات والاستشارة الضريبية', 'color' => '#FF9F43', 'is_active' => true],
            ['name' => 'قسم الموارد البشرية', 'code' => 'HR', 'description' => 'قسم الموارد البشرية', 'color' => '#EA5455', 'is_active' => true],
            ['name' => 'قسم الإدارة', 'code' => 'ADM', 'description' => 'قسم الإدارة والسكرتارية', 'color' => '#00CFE8', 'is_active' => true],
        ];

        $createdDepartments = [];
        foreach ($departments as $dept) {
            $createdDepartments[] = Department::updateOrCreate(
                ['code' => $dept['code']],
                $dept
            );
        }

        // Create Designations (مكتب محاسبة)
        $designations = [
            ['name' => 'مدير المكتب', 'name_ar' => 'مدير المكتب', 'level' => 'manager', 'description' => 'مدير المكتب', 'is_active' => true],
            ['name' => 'مراجع قانوني', 'name_ar' => 'مراجع قانوني', 'level' => 'senior', 'description' => 'مراجع حسابات قانوني', 'is_active' => true],
            ['name' => 'محاسب أول', 'name_ar' => 'محاسب أول', 'level' => 'senior', 'description' => 'محاسب أول', 'is_active' => true],
            ['name' => 'محاسب', 'name_ar' => 'محاسب', 'level' => 'mid', 'description' => 'محاسب', 'is_active' => true],
            ['name' => 'أخصائي ضرائب', 'name_ar' => 'أخصائي ضرائب', 'level' => 'mid', 'description' => 'أخصائي ضرائب', 'is_active' => true],
            ['name' => 'سكرتير', 'name_ar' => 'سكرتير', 'level' => 'mid', 'description' => 'سكرتير مكتب', 'is_active' => true],
            ['name' => 'مدير موارد بشرية', 'name_ar' => 'مدير موارد بشرية', 'level' => 'manager', 'description' => 'مدير موارد بشرية', 'is_active' => true],
            ['name' => 'محاسب تحت التمرين', 'name_ar' => 'محاسب تحت التمرين', 'level' => 'junior', 'description' => 'محاسب تحت التمرين', 'is_active' => true],
        ];

        $createdDesignations = [];
        foreach ($designations as $des) {
            $createdDesignations[] = Designation::updateOrCreate(
                ['name' => $des['name']],
                $des
            );
        }

        // Create Shifts
        $shifts = [
            [
                'name' => 'Morning Shift',
                'name_ar' => 'وردية صباحية',
                'shift_type' => 'regular',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'duration_minutes' => 540,
                'break_start_time' => '12:00:00',
                'break_end_time' => '13:00:00',
                'break_duration_minutes' => 60,
                'working_days' => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
                'color' => '#7367F0',
                'is_active' => true,
            ],
            [
                'name' => 'Night Shift',
                'name_ar' => 'وردية ليلية',
                'shift_type' => 'night',
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'duration_minutes' => 480,
                'break_start_time' => '02:00:00',
                'break_end_time' => '02:30:00',
                'break_duration_minutes' => 30,
                'working_days' => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
                'color' => '#28C76F',
                'is_active' => true,
            ],
            [
                'name' => 'Flexible Shift',
                'name_ar' => 'وردية مرنة',
                'shift_type' => 'flexible',
                'start_time' => '09:00:00',
                'end_time' => '18:00:00',
                'duration_minutes' => 540,
                'break_start_time' => '13:00:00',
                'break_end_time' => '14:00:00',
                'break_duration_minutes' => 60,
                'working_days' => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
                'color' => '#FF9F43',
                'is_active' => true,
            ],
        ];

        $createdShifts = [];
        foreach ($shifts as $shift) {
            $createdShifts[] = Shift::updateOrCreate(
                ['name' => $shift['name']],
                $shift
            );
        }

        // Create Leave Types
        $leaveTypes = [
            [
                'name' => 'Annual Leave',
                'name_ar' => 'إجازة سنوية',
                'description' => 'إجازة سنوية مدفوعة',
                'max_days_per_year' => 21,
                'is_paid' => true,
                'requires_approval' => true,
                'is_carry_forward' => true,
                'color' => '#7367F0',
                'is_active' => true,
            ],
            [
                'name' => 'Sick Leave',
                'name_ar' => 'إجازة مرضية',
                'description' => 'إجازة مرضية',
                'max_days_per_year' => 30,
                'is_paid' => true,
                'requires_approval' => true,
                'is_carry_forward' => false,
                'color' => '#EA5455',
                'is_active' => true,
            ],
            [
                'name' => 'Emergency Leave',
                'name_ar' => 'إجازة طارئة',
                'description' => 'إجازة طارئة',
                'max_days_per_year' => 5,
                'is_paid' => false,
                'requires_approval' => true,
                'is_carry_forward' => false,
                'color' => '#FF9F43',
                'is_active' => true,
            ],
            [
                'name' => 'Maternity Leave',
                'name_ar' => 'إجازة أمومة',
                'description' => 'إجازة أمومة',
                'max_days_per_year' => 90,
                'is_paid' => true,
                'requires_approval' => true,
                'is_carry_forward' => false,
                'color' => '#00CFE8',
                'is_active' => true,
            ],
        ];

        $createdLeaveTypes = [];
        foreach ($leaveTypes as $lt) {
            $createdLeaveTypes[] = LeaveType::updateOrCreate(
                ['name' => $lt['name']],
                $lt
            );
        }

        // Update existing users with HR data (only if they don't have HR data already)
        $users = User::whereIn('role', ['admin', 'employee', 'staff', 'superadmin'])->get();

        if ($users->count() > 0) {
            foreach ($users as $index => $user) {
                // Only update if user doesn't have department/designation already
                if (! $user->department_id || ! $user->designation_id) {
                    $user->update([
                        'department_id' => $user->department_id ?? $createdDepartments[array_rand($createdDepartments)]->id,
                        'designation_id' => $user->designation_id ?? $createdDesignations[array_rand($createdDesignations)]->id,
                        'employee_code' => $user->employee_code ?? ('EMP'.str_pad($user->id, 4, '0', STR_PAD_LEFT)),
                        'status' => $user->status ?? 'active',
                    ]);

                    // Assign random shift if user doesn't have one
                    if ($user->shifts()->count() === 0 && rand(0, 1)) {
                        $shift = $createdShifts[array_rand($createdShifts)];
                        $user->shifts()->attach($shift->id, [
                            'effective_from' => now()->subMonths(rand(1, 6))->format('Y-m-d'),
                            'is_active' => true,
                        ]);
                    }
                }
            }
        }

        // أنواع التقدير (الحوافز) — لكل مستأجر
        $this->call(AwardTypesSeeder::class);

        // Note: We don't create demo employees in production
        // Only update existing users with HR structure
    }
}
