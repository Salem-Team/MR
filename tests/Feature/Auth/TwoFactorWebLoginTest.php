<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

#[Group('auth')]
final class TwoFactorWebLoginTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    /** @param  array<string, mixed>  $attributes */
    private function user(array $attributes = []): User
    {
        $user = User::factory()->create([
            'email' => 'web-2fa@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->forceFill($attributes)->save();

        return $user;
    }

    /** @return array<string, mixed> */
    private function twoFactor(bool $confirmed): array
    {
        return [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt(self::SECRET),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['abcd-abcd-ab'])),
            'two_factor_confirmed_at' => $confirmed ? now() : null,
        ];
    }

    private function login(bool $remember = false): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', [
            'email' => 'web-2fa@example.com',
            'password' => 'secret123',
            'remember' => $remember,
        ]);
    }

    #[Test]
    public function confirmed_two_factor_requires_a_valid_code(): void
    {
        $user = $this->user($this->twoFactor(confirmed: true));

        $this->login()->assertRedirect('/two-factor-challenge');
        $this->assertGuest('web');

        $this->post('/two-factor-challenge', ['code' => 'not-a-code'])->assertSessionHasErrors('code');
        $this->assertGuest('web');

        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp(self::SECRET)])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[Test]
    public function recovery_code_signs_the_user_in(): void
    {
        $user = $this->user($this->twoFactor(confirmed: true));

        $this->login()->assertRedirect('/two-factor-challenge');
        $this->post('/two-factor-challenge', ['recovery_code' => 'abcd-abcd-ab'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[Test]
    public function user_without_two_factor_signs_in_directly(): void
    {
        $user = $this->user();

        $this->assertStringNotContainsString('two-factor', (string) $this->login()->headers->get('Location'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[Test]
    public function unconfirmed_secret_does_not_trigger_the_challenge(): void
    {
        $user = $this->user($this->twoFactor(confirmed: false));

        $this->assertStringNotContainsString('two-factor', (string) $this->login()->headers->get('Location'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[Test]
    public function remember_me_keeps_the_token_other_devices_use(): void
    {
        $user = $this->user(['remember_token' => 'token-from-another-device']);

        $this->login(remember: true);

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('token-from-another-device', $user->fresh()->getRememberToken());
    }
}
