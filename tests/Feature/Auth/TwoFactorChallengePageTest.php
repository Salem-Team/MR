<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('auth')]
final class TwoFactorChallengePageTest extends TestCase
{
    #[Test]
    public function two_factor_challenge_without_session_redirects_to_login(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    }

    #[Test]
    public function confirm_password_page_requires_authentication(): void
    {
        $this->get('/user/confirm-password')->assertRedirect();
    }
}
