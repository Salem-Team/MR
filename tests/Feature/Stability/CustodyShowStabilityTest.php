<?php

namespace Tests\Feature\Stability;

use App\Models\Custody;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Fault-tolerance: ensure /custodies/{id} never returns raw 500.
 * - Missing resource → 404 (ModelNotFoundException)
 * - Valid resource → 200 (no unhandled exception)
 */
class CustodyShowStabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // حفظ المستندات المحاسبية يتطلب فترة مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->subYears(2), 'end_date' => now()->addYear(),
            'fiscal_year' => (int) now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_missing_custody_returns_404_not_500(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user, 'web')
            ->get(route('custodies.show', ['custody' => 999999]), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => 'test',
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(404);
    }

    public function test_existing_custody_returns_200_when_authorized(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);

        $custody = Custody::create([
            'code' => 'CUST-STAB-'.time(),
            'amount' => 10000,
            'employee_id' => $user->id,
            'status' => 'approved',
            'created_by' => $user->id,
            'given_at' => now(),
        ]);

        $response = $this->actingAs($user, 'web')
            ->get(route('custodies.show', $custody), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => 'test',
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertOk();
    }
}
