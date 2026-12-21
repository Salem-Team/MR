<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientCreatePortalAccountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function create_client_with_portal_provisions_client_role_user(): void
    {
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $admin->forceFill(['tenant_id' => 1])->save();
        $this->actingAs($admin, 'web');

        $email = 'portal-client-'.uniqid('', true).'@example.com';
        $payload = [
            'name' => 'عميل بوابة',
            'email' => $email,
            'phone' => '+201000000101',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
            'create_portal_account' => true,
            'portal_password' => 'SecureP1ss',
            'portal_password_confirmation' => 'SecureP1ss',
        ];

        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();

        $this->assertDatabaseHas('clients', ['email' => $email]);
        $user = User::where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertSame('client', $user->role);
        $this->assertTrue($user->roles()->where('slug', 'client')->exists());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('SecureP1ss', $user->password));
        $this->assertSame('SecureP1ss', $user->portal_password_recoverable);

        $response->assertSessionHas('portal_credentials', function (mixed $value): bool {
            return is_array($value)
                && ($value['email'] ?? null) !== null
                && ($value['has_password'] ?? null) === true
                && ! array_key_exists('password', $value);
        });
    }

    #[Test]
    public function portal_credentials_flash_not_set_for_user_without_copy_permission(): void
    {
        $admin = User::where('email', 'admin@demo.com')->firstOrFail();
        $admin->forceFill(['tenant_id' => 1])->save();
        $this->actingAs($admin, 'web');

        $email = 'portal-admin-test-'.uniqid('', true).'@example.com';
        $payload = [
            'name' => 'عميل بوابة',
            'email' => $email,
            'phone' => '+201000000102',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
            'create_portal_account' => true,
            'portal_password' => 'SecureP1ss',
            'portal_password_confirmation' => 'SecureP1ss',
        ];

        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();
        $response->assertSessionMissing('portal_credentials');
    }

    #[Test]
    public function create_client_without_portal_does_not_create_user(): void
    {
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->actingAs($admin, 'web');

        $email = 'no-portal-'.uniqid('', true).'@example.com';
        $payload = [
            'name' => 'عميل بدون بوابة',
            'email' => $email,
            'phone' => '+201000000103',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
            'create_portal_account' => false,
        ];

        $this->post(route('clients.store'), $payload, $this->inertiaHeaders())->assertRedirect();

        $this->assertDatabaseHas('clients', ['email' => $email]);
        $this->assertNull(User::where('email', $email)->first());
    }

    #[Test]
    public function portal_requires_strong_password(): void
    {
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->actingAs($admin, 'web');

        $email = 'weak-pass-'.uniqid('', true).'@example.com';
        $payload = [
            'name' => 'عميل',
            'email' => $email,
            'phone' => '+201000000104',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
            'create_portal_account' => true,
            'portal_password' => 'password',
            'portal_password_confirmation' => 'password',
        ];

        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());
        $response->assertSessionHasErrors('portal_password');
        $errors = session('errors');
        $this->assertNotNull($errors);
        $this->assertStringContainsString('حرف', (string) $errors->first('portal_password'));
        $this->assertNull(Client::where('email', $email)->first());
    }

    #[Test]
    public function client_show_includes_portal_credentials_view_for_authorized_user(): void
    {
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $admin->forceFill(['tenant_id' => 1])->save();
        $this->actingAs($admin, 'web');

        $email = 'portal-show-'.uniqid('', true).'@example.com';
        $client = Client::create([
            'name' => 'عميل عرض',
            'email' => $email,
            'phone' => '+201000000105',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
            'tenant_id' => 1,
        ]);

        $plain = 'SecureP1ss';
        $u = User::factory()->create([
            'email' => $client->email,
            'role' => 'client',
            'password' => bcrypt($plain),
            'portal_password_recoverable' => $plain,
            'tenant_id' => $client->tenant_id,
        ]);
        $u->syncRoles([\App\Models\Role::where('slug', 'client')->firstOrFail()->id]);

        $r = $this->get(route('clients.show', $client), $this->inertiaHeaders());
        $r->assertOk();
        $this->assertInertiaLike($r, 'Clients/Show', ['portal_credentials_view']);
        $this->assertInertiaPropPathEquals($r, 'portal_credentials_view.email', $client->email);
        $this->assertInertiaPropPathEquals($r, 'portal_credentials_view.has_password', true);
    }

    #[Test]
    public function portal_password_json_requires_copy_permission(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $super->forceFill(['tenant_id' => 1])->save();
        $admin = User::where('email', 'admin@demo.com')->firstOrFail();
        $admin->forceFill(['tenant_id' => 1])->save();

        $client = Client::create([
            'name' => 'عميل',
            'email' => 'portal-json-'.uniqid('', true).'@example.com',
            'status' => 'active',
            'tenant_id' => 1,
        ]);
        $plain = 'SecureP1ss';
        User::factory()->create([
            'email' => $client->email,
            'role' => 'client',
            'password' => bcrypt($plain),
            'portal_password_recoverable' => $plain,
            'tenant_id' => $client->tenant_id,
        ]);

        $this->actingAs($admin, 'web')
            ->getJson(route('clients.portal-password', $client))
            ->assertForbidden();

        $this->actingAs($super, 'web')
            ->getJson(route('clients.portal-password', $client))
            ->assertOk()
            ->assertJson(['password' => $plain]);
    }
}
