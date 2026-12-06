<?php

namespace Database\Seeders;

use App\Models\CalendarEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class CalendarEventSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Seeding Calendar Events...');

        $adminUser = User::where('role', 'admin')->orWhere('role', 'superadmin')->first();
        $staffUsers = User::whereIn('role', ['staff', 'admin', 'superadmin'])->get();

        if (! $adminUser || $staffUsers->isEmpty()) {
            $adminUser = User::first();
            $staffUsers = User::take(3)->get();
        }

        if (! $adminUser) {
            $this->command->warn('No users found. Skipping Calendar Event seeding.');

            return;
        }

        $eventsData = [
            [
                'title' => 'اجتماع مراجعة الملف',
                'description' => 'مناقشة تقدم ملف المراجعة والتخطيط للمرحلة القادمة',
                'type' => 'meeting',
                'start_date' => Carbon::now()->addDays(3)->setTime(9, 0),
                'end_date' => Carbon::now()->addDays(3)->setTime(10, 0),
                'color' => '#997B1B',
                'user_id' => $adminUser->id,
                'is_public' => true,
            ],
            [
                'title' => 'موعد تسليم العميل',
                'description' => 'تسليم النسخة النهائية من الملف للعميل',
                'type' => 'project',
                'start_date' => Carbon::now()->addDays(5)->setTime(14, 0),
                'end_date' => Carbon::now()->addDays(5)->setTime(15, 0),
                'color' => '#3B82F6',
                'user_id' => $adminUser->id,
                'is_public' => true,
            ],
            [
                'title' => 'مراجعة فريق المراجعة',
                'description' => 'مراجعة ملفات الربع القادم ومواعيد التسليم',
                'type' => 'task',
                'start_date' => Carbon::now()->addDays(7)->setTime(12, 0),
                'end_date' => Carbon::now()->addDays(7)->setTime(13, 0),
                'color' => '#10B981',
                'user_id' => $staffUsers->random()->id,
                'is_public' => true,
            ],
            [
                'title' => 'تذكير دفع الفاتورة',
                'description' => 'تذكير بدفع فاتورة الخدمات الشهرية',
                'type' => 'reminder',
                'start_date' => Carbon::now()->addDays(10)->setTime(10, 0),
                'end_date' => Carbon::now()->addDays(10)->setTime(10, 30),
                'color' => '#F59E0B',
                'user_id' => $adminUser->id,
                'is_public' => false,
            ],
            [
                'title' => 'عطلة رسمية',
                'description' => 'يوم العيد الوطني',
                'type' => 'holiday',
                'start_date' => Carbon::now()->addDays(15)->setTime(0, 0),
                'end_date' => Carbon::now()->addDays(15)->setTime(23, 59),
                'color' => '#8B5CF6',
                'all_day' => true,
                'user_id' => $adminUser->id,
                'is_public' => true,
            ],
            [
                'title' => 'اجتماع إدارة',
                'description' => 'اجتماع دوري مع فريق الإدارة',
                'type' => 'meeting',
                'start_date' => Carbon::now()->addDays(1)->setTime(11, 0),
                'end_date' => Carbon::now()->addDays(1)->setTime(12, 0),
                'color' => '#997B1B',
                'user_id' => $staffUsers->random()->id,
                'attendees' => [$adminUser->id, $staffUsers->random()->id],
                'is_public' => true,
            ],
        ];

        foreach ($eventsData as $data) {
            CalendarEvent::firstOrCreate(
                [
                    'title' => $data['title'],
                    'start_date' => $data['start_date'],
                ],
                $data
            );
        }

        $this->command->info('Calendar Events seeded successfully!');
    }
}
