<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AllModulesSeeder extends Seeder
{
    /**
     * Run the database seeds for all modules.
     */
    public function run(): void
    {
        $this->command->info('🌱 Starting comprehensive database seeding...');
        $this->command->newLine();

        // 1. Users and Roles
        $this->command->info('👥 Seeding Users and Roles...');
        $this->call([
            UserSeeder::class,
            RolesAndPermissionsSeeder::class,
        ]);
        $this->command->info('✅ Users and Roles seeded!');
        $this->command->newLine();

        // 2. Clients
        $this->command->info('👤 Seeding Clients...');
        $this->call([
            ClientSeeder::class,
        ]);
        $this->command->info('✅ Clients seeded!');
        $this->command->newLine();

        // 3. HR Module
        $this->command->info('👔 Seeding HR Module...');
        $this->call([
            HRModuleSeeder::class,
            SalarySeeder::class,
            AttendanceLogsSeeder::class,
        ]);
        $this->command->info('✅ HR Module seeded!');
        $this->command->newLine();

        // 4. Work Module (Projects & Tasks)
        $this->command->info('💼 Seeding Work Module...');
        $this->call([
            WorkModuleSeeder::class,
        ]);
        $this->command->info('✅ Work Module seeded!');
        $this->command->newLine();

        // 5. Finance Module
        $this->command->info('💰 Seeding Finance Module...');
        $this->call([
            ChartOfAccountsSeeder::class,
            FinanceDemoSeeder::class,
            JournalEntriesSeeder::class,
            FinanceExtendedDemoSeeder::class,
        ]);
        $this->command->info('✅ Finance Module seeded!');
        $this->command->newLine();

        // 6. Inventory Module
        $this->command->info('📦 Seeding Inventory Module...');
        $this->call([
            InventorySeeder::class,
        ]);
        $this->command->info('✅ Inventory Module seeded!');
        $this->command->newLine();

        // 6.5. Transport Module (needs Inventory first)
        $this->command->info('🚗 Seeding Transport Module...');
        $this->call([
            TransportModuleSeeder::class,
        ]);
        $this->command->info('✅ Transport Module seeded!');
        $this->command->newLine();

        // 6.6. Branches and Custodies Module
        $this->command->info('🏢 Seeding Branches and Custodies Module...');
        $this->call([
            BranchesAndCustodiesSeeder::class,
        ]);
        $this->command->info('✅ Branches and Custodies Module seeded!');
        $this->command->newLine();

        // 7. Calendar Module
        $this->command->info('📅 Seeding Calendar Module...');
        $this->call([
            CalendarEventSeeder::class,
        ]);
        $this->command->info('✅ Calendar Module seeded!');
        $this->command->newLine();

        // 8. Tickets Module
        $this->command->info('🎫 Seeding Tickets Module...');
        $this->call([
            TicketSeeder::class,
        ]);
        $this->command->info('✅ Tickets Module seeded!');
        $this->command->newLine();

        // 9. QR Module
        $this->command->info('📱 Seeding QR Module...');
        $this->call([
            QrCodeSeeder::class,
        ]);
        $this->command->info('✅ QR Module seeded!');
        $this->command->newLine();

        if (filter_var((string) env('QA_SEED_USERS', ''), FILTER_VALIDATE_BOOLEAN)) {
            $this->command->info('🧪 QA certification users (QA_SEED_USERS=true)...');
            $this->call(QaCertificationUsersSeeder::class);
            $this->command->info('✅ QA users seeded!');
            $this->command->newLine();
        }

        $this->command->info('🎉 All modules seeded successfully!');
    }
}
