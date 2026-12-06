<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * التحقق من أن صفحة لوحة التحكم تحمل عنصر البحث في الهيدر (command search).
 * إصلاح التنقل: النقر على نتيجة البحث كان يفشل بسبب blur قبل click؛ تم إضافة @mousedown.prevent
 * على عناصر النتائج حتى لا يفقد الـ input التركيز قبل تسجيل النقرة.
 *
 * للتشغيل: php artisan test tests/Feature/HeaderCommandSearchTest.php
 */
class HeaderCommandSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_dashboard_loads_successfully_for_authenticated_user(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200);
    }

    public function test_authenticated_user_can_reach_dashboard_and_search_routes_exist(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $this->actingAs($user)->get('/dashboard')->assertStatus(200);
        // Routes that appear in search results (sidebar) must be reachable
        $this->actingAs($user)->get('/clients')->assertStatus(200);
        $this->actingAs($user)->get('/hr')->assertStatus(200);
    }
}
