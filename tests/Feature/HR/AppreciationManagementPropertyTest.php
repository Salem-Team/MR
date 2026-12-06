<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\AwardType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Appreciation management completeness
 *
 * Feature: hr-module
 * Property 25: Appreciation management completeness
 *
 * Validates: Requirements 6.1, 6.5, 6.6
 *
 * For any appreciation created, the system should support different award types,
 * track totals per employee, and handle public/private visibility correctly
 */
class AppreciationManagementPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'employee_code' => 'ADMIN'.uniqid('', true),
        ]);

        $role = Role::where('slug', 'admin')->first()
            ?? Role::where('slug', 'superadmin')->first();
        if ($role) {
            $admin->syncRoles([$role->id]);
            $admin->clearPermissionSlugsCache();
        }

        Auth::login($admin);
    }

    private function makeEmployee(): User
    {
        return User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);
    }

    /**
     * Property Test: Appreciation creation must support all award types
     */
    #[Test]
    public function test_appreciation_supports_all_award_types()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->runAwardTypeSupportTest();
        }
    }

    private function runAwardTypeSupportTest(): void
    {
        $employee = $this->makeEmployee();

        $awardType = AwardType::factory()->create([
            'name' => 'Test Award '.uniqid('', true),
            'default_amount' => rand(100, 1000),
            'description' => 'Test award description',
            'is_active' => true,
        ]);

        $appreciationData = [
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'award_name' => 'Test Appreciation '.uniqid('', true),
            'description' => 'Test appreciation description '.uniqid('', true),
            'achievement' => 'إنجاز اختباري '.uniqid('', true),
            'value' => rand(50, 500),
            'award_date' => now()->subDays(rand(0, 30))->format('Y-m-d'),
            'is_public' => rand(0, 1) === 1,
        ];

        $response = $this->postJson('/hr/appreciations', $appreciationData);

        $response->assertStatus(201);

        $appreciation = Appreciation::where('user_id', $employee->id)
            ->where('award_type_id', $awardType->id)
            ->first();

        $this->assertNotNull($appreciation, 'Appreciation must be created');
        $this->assertEquals($awardType->id, $appreciation->award_type_id, 'Award type must be correctly associated');
        $this->assertEquals($appreciationData['award_name'], $appreciation->award_name, 'Award name must be preserved');
        $this->assertEquals($appreciationData['description'], $appreciation->description, 'Description must be preserved');
        $this->assertEquals($appreciationData['value'], $appreciation->value, 'Value must be preserved');
        $this->assertEquals($appreciationData['is_public'], $appreciation->is_public, 'Visibility must be preserved');

        $this->assertNotNull($appreciation->awardType, 'Award type relationship must exist');
        $this->assertEquals($awardType->name, $appreciation->awardType->name, 'Award type name must match');

        $appreciation->forceDelete();
        $awardType->forceDelete();
        $employee->forceDelete();
    }

    /**
     * Property Test: Employee appreciation totals must be tracked accurately
     */
    #[Test]
    public function test_employee_appreciation_totals_tracking()
    {
        for ($i = 0; $i < 15; $i++) {
            $this->runAppreciationTotalsTrackingTest();
        }
    }

    private function runAppreciationTotalsTrackingTest(): void
    {
        $employee = $this->makeEmployee();

        $awardTypes = AwardType::factory()->count(rand(2, 5))->create(['is_active' => true]);

        $appreciationCount = rand(1, 10);
        $totalValue = 0;
        $createdAppreciations = [];

        for ($j = 0; $j < $appreciationCount; $j++) {
            $awardType = $awardTypes->random();
            $value = rand(50, 500);
            $totalValue += $value;

            $appreciation = Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'award_name' => 'Appreciation '.($j + 1),
                'description' => 'Test description',
                'achievement' => 'إنجاز اختباري',
                'value' => $value,
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => rand(0, 1) === 1,
            ]);

            $createdAppreciations[] = $appreciation;
        }

        $response = $this->getJson("/hr/appreciations?user_id={$employee->id}");

        $response->assertStatus(200);

        $employeeAppreciations = Appreciation::where('user_id', $employee->id)->get();

        $this->assertCount(
            $appreciationCount,
            $employeeAppreciations,
            "Employee should have exactly {$appreciationCount} appreciations"
        );

        $actualTotalValue = $employeeAppreciations->sum('value');
        $this->assertEquals(
            $totalValue,
            $actualTotalValue,
            "Total appreciation value should be {$totalValue}, got {$actualTotalValue}"
        );

        foreach ($createdAppreciations as $appreciation) {
            $this->assertEquals($employee->id, $appreciation->user_id, 'Each appreciation must belong to the employee');
            $this->assertContains($appreciation->award_type_id, $awardTypes->pluck('id')->toArray(), 'Award type must be valid');
        }

        foreach ($createdAppreciations as $appreciation) {
            $appreciation->forceDelete();
        }
        foreach ($awardTypes as $awardType) {
            $awardType->forceDelete();
        }
        $employee->forceDelete();
    }

    /**
     * Property Test: Public/private visibility must be handled correctly
     */
    #[Test]
    public function test_appreciation_visibility_handling()
    {
        for ($i = 0; $i < 15; $i++) {
            $this->runVisibilityHandlingTest();
        }
    }

    private function runVisibilityHandlingTest(): void
    {
        $employees = collect([
            $this->makeEmployee(),
            $this->makeEmployee(),
            $this->makeEmployee(),
        ]);

        $awardType = AwardType::factory()->create(['is_active' => true]);
        $publicAppreciations = [];
        $privateAppreciations = [];

        foreach ($employees as $employee) {
            $publicAppreciation = Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'award_name' => 'Public Appreciation '.uniqid('', true),
                'description' => 'Public description',
                'achievement' => 'إنجاز معلن',
                'value' => rand(100, 500),
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => true,
            ]);

            $privateAppreciation = Appreciation::create([
                'user_id' => $employee->id,
                'award_type_id' => $awardType->id,
                'award_name' => 'Private Appreciation '.uniqid('', true),
                'description' => 'Private description',
                'achievement' => 'إنجاز خاص',
                'value' => rand(100, 500),
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => false,
            ]);

            $publicAppreciations[] = $publicAppreciation;
            $privateAppreciations[] = $privateAppreciation;
        }

        $response = $this->get('/hr/appreciations-board');

        $response->assertStatus(200);

        $boardPage = $response->viewData('page')['props']['appreciations'] ?? [];
        $boardItems = is_array($boardPage)
            ? ($boardPage['data'] ?? $boardPage)
            : $boardPage->items();
        $boardAppreciationIds = collect($boardItems)->pluck('id')->toArray();

        foreach ($publicAppreciations as $publicAppreciation) {
            $this->assertContains(
                $publicAppreciation->id,
                $boardAppreciationIds,
                "Public appreciation {$publicAppreciation->id} should appear on the board"
            );
        }

        foreach ($privateAppreciations as $privateAppreciation) {
            $this->assertNotContains(
                $privateAppreciation->id,
                $boardAppreciationIds,
                "Private appreciation {$privateAppreciation->id} should not appear on the board"
            );
        }

        foreach ($publicAppreciations as $appreciation) {
            $this->assertTrue($appreciation->is_public, 'Public appreciation must have is_public = true');
        }

        foreach ($privateAppreciations as $appreciation) {
            $this->assertFalse($appreciation->is_public, 'Private appreciation must have is_public = false');
        }

        foreach (array_merge($publicAppreciations, $privateAppreciations) as $appreciation) {
            $appreciation->forceDelete();
        }
        $awardType->forceDelete();
        foreach ($employees as $employee) {
            $employee->forceDelete();
        }
    }

    /**
     * Property Test: Certificate file handling must work correctly
     */
    #[Test]
    public function test_appreciation_certificate_file_handling()
    {
        for ($i = 0; $i < 10; $i++) {
            $this->runCertificateFileHandlingTest();
        }
    }

    private function runCertificateFileHandlingTest(): void
    {
        $employee = $this->makeEmployee();

        $awardType = AwardType::factory()->create(['is_active' => true]);

        $certificateFile = UploadedFile::fake()->create(
            'certificate_'.uniqid('', true).'.pdf',
            rand(100, 1000),
            'application/pdf'
        );

        $appreciationData = [
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'award_name' => 'Appreciation with Certificate '.uniqid('', true),
            'description' => 'Test description',
            'achievement' => 'إنجاز مع شهادة',
            'value' => rand(100, 500),
            'award_date' => now()->format('Y-m-d'),
            'is_public' => true,
            'certificate' => $certificateFile,
        ];

        $response = $this->postJson('/hr/appreciations', $appreciationData);

        $response->assertStatus(201);

        $appreciation = Appreciation::where('user_id', $employee->id)
            ->where('award_name', $appreciationData['award_name'])
            ->first();

        $this->assertNotNull($appreciation, 'Appreciation must be created');
        $this->assertNotNull($appreciation->certificate_path, 'Certificate path must be stored');

        $this->assertTrue(
            Storage::disk('public')->exists($appreciation->certificate_path),
            'Certificate file must be stored in storage'
        );

        $downloadResponse = $this->get("/hr/appreciations/{$appreciation->id}/download-certificate");
        $downloadResponse->assertStatus(200);

        if ($appreciation->certificate_path) {
            Storage::disk('public')->delete($appreciation->certificate_path);
        }
        $appreciation->forceDelete();
        $awardType->forceDelete();
        $employee->forceDelete();
    }
}
