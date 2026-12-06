<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SanctumMaxTokensPerUserTest extends TestCase
{
    #[Test]
    public function max_tokens_config_trims_oldest_tokens_after_login(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        Config::set('sanctum.max_tokens_per_user', 2);

        try {
            $user = User::factory()->create([
                'email' => 'cap@example.test',
                'password' => Hash::make('password'),
                'status' => 'active',
            ]);

            foreach (range(1, 4) as $_) {
                $res = $this->postJson('/api/auth/login', [
                    'email' => 'cap@example.test',
                    'password' => 'password',
                ]);
                $res->assertStatus(201);
            }

            $this->assertSame(2, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
            $this->assertSame(2, UserSession::query()->where('user_id', $user->id)->count());
        } finally {
            Config::set('sanctum.max_tokens_per_user', null);
        }
    }
}
