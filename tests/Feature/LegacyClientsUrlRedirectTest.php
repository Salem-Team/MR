<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyClientsUrlRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_clients_urls_redirect_to_leads(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/clients')->assertRedirect(url('leads'));
        $this->get('/clients/5/edit?tab=1')->assertRedirect(url('leads/5/edit').'?tab=1');
    }
}
