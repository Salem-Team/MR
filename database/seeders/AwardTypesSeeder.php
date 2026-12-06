<?php

namespace Database\Seeders;

use App\Models\AwardType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * أنواع تقدير افتراضية لكل مستأجر — مطلوبة لشاشة الحوافز والتقدير.
 */
class AwardTypesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('award_types')) {
            return;
        }

        $tenantId = Tenant::query()->orderBy('id')->value('id')
            ?? User::query()->whereNotNull('tenant_id')->value('tenant_id');

        if ($tenantId === null) {
            $this->command?->warn('AwardTypesSeeder: لم يُعثر على tenant_id — تخطّي البذور (شغّل seed بعد تهيئة المستأجر).');

            return;
        }

        $defaults = [
            [
                'name' => 'Employee of the Month',
                'name_ar' => 'موظف الشهر',
                'description' => 'تقدير شهري للتميز في الأداء',
                'type' => 'recognition',
                'default_amount' => 0,
                'icon' => 'tabler-star',
                'color' => '#F59E0B',
            ],
            [
                'name' => 'Excellence Award',
                'name_ar' => 'جائزة التميز',
                'description' => 'إنجاز استثنائي أو مشروع مميز',
                'type' => 'achievement',
                'default_amount' => 500,
                'icon' => 'tabler-award',
                'color' => '#7367F0',
            ],
            [
                'name' => 'Performance Bonus',
                'name_ar' => 'مكافأة أداء',
                'description' => 'حافز مالي مرتبط بالأهداف',
                'type' => 'bonus',
                'default_amount' => 1000,
                'icon' => 'tabler-currency-pound',
                'color' => '#28C76F',
            ],
            [
                'name' => 'Thank You Recognition',
                'name_ar' => 'شكر وتقدير',
                'description' => 'تقدير غير مالي',
                'type' => 'recognition',
                'default_amount' => 0,
                'icon' => 'tabler-heart',
                'color' => '#EA5455',
            ],
        ];

        foreach ($defaults as $row) {
            AwardType::withoutGlobalScope('tenant')->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'name' => $row['name'],
                ],
                array_merge($row, [
                    'tenant_id' => $tenantId,
                    'is_active' => true,
                ])
            );
        }
    }
}
