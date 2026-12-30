<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypesSeeder extends Seeder
{
    public function run(): void
    {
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
                'requires_attachment' => true,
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

        foreach ($leaveTypes as $lt) {
            // firstOrCreate: إعادة تشغيل الـ seeder لا تمسح ما ضبطه المستخدم من الإعدادات
            LeaveType::firstOrCreate(['name' => $lt['name']], $lt);
        }
    }
}
