<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        if (Warehouse::exists()) {
            return;
        }
        Warehouse::create([
            'name' => 'المخزن الرئيسي',
            'code' => 'WH-MAIN',
            'location' => 'المقر الرئيسي',
            'description' => 'المخزن الافتراضي',
            'is_active' => true,
        ]);
    }
}
