<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Models\UserInvite;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityHardeningFeatureTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    public function test_open_registration_forbidden_in_production_even_if_allow_config_true(): void
    {
        $this->app['env'] = 'production';
        Config::set('security.allow_public_registration', true);

        $this->postJson('/api/v1/auth/register', [
            'username' => 'u1',
            'email' => 'u1@example.com',
            'password' => 'password123',
        ])->assertStatus(403)
            ->assertJsonFragment(['code' => 'REGISTRATION_DISABLED']);
    }

    public function test_api_health_production_returns_only_status_ok(): void
    {
        $this->app['env'] = 'production';

        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_api_login_rate_limited_after_repeated_failed_attempts_when_force_enabled(): void
    {
        Config::set('security.force_api_login_rate_limit', true);

        User::factory()->create([
            'email' => 'ratelimit@example.com',
            'password' => Hash::make('correct-password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'ratelimit@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(400);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'ratelimit@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_api_register_forbidden_without_invite_when_public_registration_disabled(): void
    {
        Config::set('security.allow_public_registration', false);

        $this->postJson('/api/v1/auth/register', [
            'username' => 'u1',
            'email' => 'u1@example.com',
            'password' => 'password123',
        ])->assertStatus(403)
            ->assertJsonFragment(['code' => 'REGISTRATION_DISABLED']);
    }

    public function test_legacy_api_auth_register_also_requires_invite_when_public_disabled(): void
    {
        Config::set('security.allow_public_registration', false);

        $this->postJson('/api/auth/register', [
            'username' => 'u1',
            'email' => 'u1@example.com',
            'password' => 'password123',
        ])->assertStatus(403)
            ->assertJsonFragment(['code' => 'REGISTRATION_DISABLED']);
    }

    public function test_web_register_post_is_disabled(): void
    {
        $this->post('/register', [
            'name' => 'X',
            'email' => 'x@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();
    }

    public function test_web_register_get_redirects_to_login(): void
    {
        $this->get('/register')->assertRedirect(route('login'));
    }

    public function test_api_register_succeeds_with_valid_invite_when_public_registration_disabled(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        Config::set('security.allow_public_registration', false);

        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active']);
        $issued = UserInvite::issue('newuser@example.com', $admin->id, null, 24);

        $this->postJson('/api/v1/auth/register', [
            'username' => 'Invited',
            'email' => 'newuser@example.com',
            'password' => 'SecurePass1!',
            'invite_token' => $issued['plain_token'],
        ])->assertCreated()
            ->assertJsonStructure(['userData']);

        $this->assertDatabaseHas('users', ['email' => 'newuser@example.com']);
        $this->assertNotNull($issued['invite']->fresh()->used_at);
    }

    public function test_admin_cannot_assign_superadmin_role_via_user_access(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $superRole = Role::query()->where('slug', 'superadmin')->firstOrFail();
        $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
        $employeeRole = Role::query()->where('slug', 'employee')->firstOrFail();

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $admin->syncRoles([$adminRole->id]);

        $target = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $target->syncRoles([$employeeRole->id]);

        $this->actingAs($admin);

        $this->putJson(route('user-access.update', $target), [
            'roles' => [$superRole->id],
        ])->assertStatus(403);
    }

    public function test_api_login_returns_two_factor_challenge_when_enabled(): void
    {
        Config::set('security.api_token_http_only', false);

        $secret = 'JBSWY3DPEHPK3PXP';
        User::factory()->create([
            'email' => '2fa@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user = User::query()->where('email', '2fa@example.com')->firstOrFail();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['abcd-abcd-ab'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $login = $this->postJson('/api/auth/login', [
            'email' => '2fa@example.com',
            'password' => 'secret123',
        ])->assertOk()
            ->assertJson(['two_factor_required' => true]);

        $challenge = (string) $login->json('login_challenge');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->postJson('/api/auth/two-factor-challenge', [
            'login_challenge' => $challenge,
            'code' => $code,
        ])->assertCreated()
            ->assertJsonStructure(['userData']);
    }

    public function test_api_two_factor_challenge_rate_limited_after_many_bad_otps(): void
    {
        Config::set('security.api_token_http_only', false);
        Config::set('security.force_api_login_rate_limit', true);

        $secret = 'JBSWY3DPEHPK3PXP';
        User::factory()->create([
            'email' => '2fa-rate@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user = User::query()->where('email', '2fa-rate@example.com')->firstOrFail();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['abcd-abcd-ab'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $login = $this->postJson('/api/auth/login', [
            'email' => '2fa-rate@example.com',
            'password' => 'secret123',
        ])->assertOk();

        $challenge = (string) $login->json('login_challenge');

        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/api/auth/two-factor-challenge', [
                'login_challenge' => $challenge,
                'code' => '000000',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/two-factor-challenge', [
            'login_challenge' => $challenge,
            'code' => '000000',
        ])->assertStatus(429);
    }

    public function test_sensitive_health_detailed_requires_auth_when_secured(): void
    {
        Config::set('api_security.secure_sensitive_health', true);

        $this->getJson('/api/health/detailed')->assertUnauthorized();
    }
}
