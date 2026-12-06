<?php

namespace Tests\Feature\Tickets;

use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Controller-level guard: role column `client` must not change status/assignment.
 * `can:` middleware is bypassed here so we assert the controller abort, not redirect behavior.
 */
class ClientTicketWorkflowGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function client_role_cannot_patch_ticket_status_or_assign(): void
    {
        $this->withoutMiddleware(Authorize::class);

        $user = User::factory()->create([
            'role' => 'client',
            'email' => 'portal-guard@test.com',
            'status' => 'active',
        ]);

        $client = Client::query()->create([
            'name' => 'Guard Co',
            'email' => 'portal-guard@test.com',
            'status' => 'active',
        ]);

        $ticket = Ticket::query()->create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Client ticket',
            'description' => 'Body',
            'requester_id' => $user->id,
            'client_id' => $client->id,
            'status' => 'open',
            'priority' => 'medium',
            'type' => 'support',
        ]);

        $this->actingAs($user)->patch("/tickets/{$ticket->id}/status", [
            'status' => 'closed',
        ])->assertForbidden();

        $this->actingAs($user)->patch("/tickets/{$ticket->id}/assign", [
            'assigned_to' => null,
        ])->assertForbidden();
    }
}
