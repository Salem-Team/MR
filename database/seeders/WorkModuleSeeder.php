<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class WorkModuleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ProjectsSeeder::class,
            TasksSeeder::class,
            RoadmapSeeder::class,
            KPISeeder::class,
        ]);
    }
}
