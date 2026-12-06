<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserLinkedClientResolutionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function non_client_role_has_no_linked_client(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin@example.com',
        ]);

        $this->assertNull($user->resolveLinkedClientId());
        $this->assertNull($user->resolveLinkedClient());
    }

    #[Test]
    public function client_role_resolves_id_and_model_case_insensitively_with_single_underlying_load(): void
    {
        $client = Client::query()->create([
            'name' => 'Linked Co',
            'email' => 'Portal@Example.COM',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'role' => 'client',
            'email' => 'portal@example.com',
        ]);

        $this->assertSame($client->id, $user->resolveLinkedClientId());
        $resolved = $user->resolveLinkedClient();
        $this->assertNotNull($resolved);
        $this->assertSame($client->id, $resolved->id);
        $this->assertSame('Portal@Example.COM', $resolved->email);
    }
}
