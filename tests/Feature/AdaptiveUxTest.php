<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdaptiveUxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function inertia_shares_adaptive_ux_payload_for_authenticated_user(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user, 'web')
            ->get('/dashboard', $this->inertiaHeaders());

        $response->assertOk();
        $parsed = $this->inertiaPageFromTestResponse($response);
        $adaptive = $parsed['props']['adaptive_ux'] ?? null;
        $this->assertIsArray($adaptive);
        $this->assertArrayHasKey('enabled', $adaptive);
        $this->assertArrayHasKey('context', $adaptive);
        $this->assertArrayHasKey('shortcuts', $adaptive);
        $this->assertArrayHasKey('suggestions', $adaptive);
        $this->assertArrayHasKey('friction', $adaptive);
        $this->assertArrayHasKey('ui_mode', $adaptive);
        $this->assertArrayHasKey('role', $adaptive);
        $this->assertContains($adaptive['ui_mode'], ['guided', 'standard', 'dense'], 'ui_mode should map from context');
    }

    #[Test]
    public function adaptive_ux_shortcuts_reflect_page_views(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ux_product_events')) {
            $this->markTestSkipped('ux_product_events missing');
        }

        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);

        Cache::forget('adaptive_ux:v2:user:'.$user->id);

        $now = now();
        DB::table('ux_product_events')->insert([
            [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'session_id' => 't1',
                'event_type' => 'page_view',
                'path' => '/work/projects',
                'inertia_component' => null,
                'action_name' => null,
                'ab_variant' => null,
                'duration_ms' => null,
                'meta' => null,
                'created_at' => $now,
            ],
            [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'session_id' => 't1',
                'event_type' => 'page_view',
                'path' => '/work/projects',
                'inertia_component' => null,
                'action_name' => null,
                'ab_variant' => null,
                'duration_ms' => null,
                'meta' => null,
                'created_at' => $now,
            ],
        ]);

        $this->actingAs($user, 'web')
            ->get('/dashboard', $this->inertiaHeaders())
            ->assertOk();

        $payload = \Illuminate\Support\Facades\Cache::get('adaptive_ux:v2:user:'.$user->id);
        $this->assertIsArray($payload);
        $this->assertNotEmpty($payload['shortcuts']);
        $this->assertSame('/work/projects', $payload['shortcuts'][0]['path']);
    }
}
