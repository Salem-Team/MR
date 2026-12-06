<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ProductionSeeder extends Seeder
{
    /**
     * Run the database seeds for production environment.
     * This seeder only creates essential data, not demo/test data.
     *
     * Usage: php artisan db:seed --class=ProductionSeeder
     */
    public function run(): void
    {
        $this->command->info('🌱 Starting production database seeding...');
        $this->command->info('⚠️  This seeder only creates essential structure, NOT demo data.');
        $this->command->newLine();

        // 1. Users and Roles (Essential)
        $this->command->info('👥 Seeding Users and Roles...');
        $this->call([
            UserSeeder::class,
            RolesAndPermissionsSeeder::class,
        ]);
        $this->command->info('✅ Users and Roles seeded!');
        $this->command->newLine();

        // 2. HR Module - Basic structure only (departments, designations, shifts, leave types)
        // This will NOT create demo employees, only update existing users
        $this->command->info('👔 Seeding HR Module (Basic Structure Only)...');
        $this->call([
            HRModuleSeeder::class,
        ]);
        $this->command->info('✅ HR Module structure seeded!');
        $this->command->newLine();

        $this->command->info('🎉 Production seeding completed!');
        $this->command->newLine();
        $this->command->info('ℹ️  Note: Demo data was NOT seeded:');
        $this->command->info('   - No demo clients');
        $this->command->info('   - No demo projects/tasks');
        $this->command->info('   - No demo finance data');
        $this->command->info('   - No demo inventory items');
        $this->command->info('   - No demo calendar events');
        $this->command->info('   - No demo tickets');
        $this->command->info('   - No demo QR codes');
        $this->command->newLine();
        $this->command->info('ℹ️  To seed demo data for testing, use:');
        $this->command->info('   php artisan db:seed --class=AllModulesSeeder');
    }
}
