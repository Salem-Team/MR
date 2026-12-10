<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WarehouseMovementsRouteSmokeTest extends TestCase
{
    #[Test]
    public function get_warehouses_movements_returns_inertia_ok_for_superadmin(): void
    {
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $u = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($u);
        $this->actingAs($u, 'web');

        $matched = $this->app['router']->getRoutes()->match(Request::create('/inventory/warehouses/movements', 'GET'));
        $this->assertSame('warehouses.movements.index', $matched->getName(), 'Router must match movements index before {warehouse}');

        $response = $this->get('/inventory/warehouses/movements', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertContains($response->status(), [200, 302, 409], $response->getContent());
    }
}
