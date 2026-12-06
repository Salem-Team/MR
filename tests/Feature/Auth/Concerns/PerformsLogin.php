<?php

namespace Tests\Feature\Auth\Concerns;

use Illuminate\Testing\TestResponse;

trait PerformsLogin
{
    protected function getCsrfToken(): string
    {
        $this->get('/login');
        $token = session()->token();
        $this->assertNotEmpty($token);

        return $token;
    }

    protected function postLogin(string $email, string $password, bool $remember = false): TestResponse
    {
        return $this->post('/login', [
            'email' => $email,
            'password' => $password,
            'remember' => $remember,
            '_token' => $this->getCsrfToken(),
        ]);
    }
}
