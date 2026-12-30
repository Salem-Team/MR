<?php

namespace Tests\Feature;

use Tests\TestCase;

class DashboardModuleCardsTest extends TestCase
{
    public function test_dashboard_registry_is_limited_to_the_six_modules(): void
    {
        $this->assertSame(
            ['clients', 'technical_office', 'work_projects', 'work_tasks', 'work_contracts', 'finance', 'hr', 'hr_attendance', 'warehouses', 'assets', 'custodies'],
            array_keys(config('dashboard.modules'))
        );
    }

    public function test_technical_office_card_carries_its_three_counts(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->actingAs(\App\Models\User::where('email', 'superadmin@admin.com')->firstOrFail());

        $props = $this->get(route('dashboard'))->assertOk()->original->getData()['page']['props'];
        $card = collect($props['enabledModules'])->firstWhere('key', 'technical_office');

        $this->assertNotNull($card);
        $this->assertSame([0, 0, 0], array_column($card['stats'], 'value'));
    }
}
