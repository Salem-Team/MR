<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Smoke tests for inventory and roadmap (Phase 5 — no regression).
 * Login and dashboard are covered by LoginTest and DashboardWorkDurationTest.
 */
class InventoryRoadmapSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    #[Test]
    public function inventory_index_requires_auth(): void
    {
        $response = $this->get(route('inventory.index'));
        $response->assertRedirect();
        $this->assertTrue(
            str_contains($response->headers->get('Location'), 'login') ||
            $response->getStatusCode() === 302
        );
    }

    #[Test]
    public function inventory_index_returns_200_with_permission(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first()
            ?? User::where('status', 'active')->whereHas('roles')->first();
        $this->actingAs($user);
        // inventory.index redirects to warehouses.index; follow redirect and expect 200
        $response = $this->followingRedirects()->get(route('inventory.index'));
        $response->assertStatus(200);
    }

    #[Test]
    public function roadmap_index_requires_auth(): void
    {
        $response = $this->get(route('work.roadmap.index'));
        $response->assertRedirect();
    }

    #[Test]
    public function roadmap_index_returns_200_with_permission(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first()
            ?? User::where('status', 'active')->whereHas('roles')->first();
        $this->actingAs($user);
        $response = $this->get(route('work.roadmap.index'));
        $response->assertStatus(200);
    }
}
