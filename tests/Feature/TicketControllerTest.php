<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature Test: Ticket Controller
 *
 * Tests Tickets module functionality and integration
 */
class TicketControllerTest extends TestCase
{
    protected $user;

    protected $admin;

    protected $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->user = User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->agent = User::factory()->create([
            'role' => 'staff',
            'status' => 'active',
        ]);

        $this->syncRoleFor($this->user, 'employee');
        $this->syncRoleFor($this->admin, 'admin');
        $this->syncRoleFor($this->agent, 'staff');
    }

    private function syncRoleFor(User $user, string $roleSlug): void
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
    }

    /**
     * Test tickets index page
     */
    #[Test]
    public function test_tickets_index_page()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        // Act
        $response = $this->actingAs($this->user)->get('/tickets');

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Tickets/Index', ['tickets.data']);
    }

    /**
     * Test create ticket page
     */
    #[Test]
    public function test_create_ticket_page()
    {
        // Staff (not employee roster): seeded RBAC includes tickets.create.
        $response = $this->actingAs($this->agent)->get('/tickets/create');

        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Tickets/Create');
    }

    /**
     * Test store ticket
     */
    #[Test]
    public function test_store_ticket()
    {
        // Arrange
        $ticketData = [
            'subject' => 'New Ticket',
            'description' => 'Ticket description',
            'priority' => 'high',
            'type' => 'support',
        ];

        $response = $this->actingAs($this->agent)->post('/tickets', $ticketData);

        $response->assertRedirect();
        $this->assertDatabaseHas('tickets', [
            'subject' => 'New Ticket',
            'requester_id' => $this->agent->id,
        ]);
    }

    #[Test]
    public function test_store_ticket_rejects_oversized_description(): void
    {
        $limit = (int) config('tickets.text_max_chars', 65535);
        $before = Ticket::query()->count();

        $response = $this->actingAs($this->agent)->from('/tickets/create')->post('/tickets', [
            'subject' => 'Too long body',
            'description' => str_repeat('d', $limit + 1),
            'priority' => 'high',
            'type' => 'support',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('description');
        $this->assertSame($before, Ticket::query()->count());
    }

    /**
     * Test show ticket
     */
    #[Test]
    public function test_show_ticket()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        // Act
        $response = $this->actingAs($this->user)->get("/tickets/{$ticket->id}");

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'Tickets/Show', ['ticket', 'replyMessageMaxChars']);
    }

    /**
     * Test reply to ticket
     */
    #[Test]
    public function test_reply_to_ticket()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        $replyData = [
            'message' => 'This is a reply',
            'is_internal' => false,
        ];

        $response = $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/reply", $replyData);

        $response->assertRedirect();
        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->id,
            'user_id' => $this->agent->id,
            'message' => 'This is a reply',
        ]);
    }

    #[Test]
    public function test_reply_rejects_message_exceeding_max_length(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        $before = TicketMessage::query()->count();

        $limit = (int) config('tickets.reply_message_max_chars', 65535);

        $response = $this->actingAs($this->agent)->from("/tickets/{$ticket->id}")
            ->post("/tickets/{$ticket->id}/reply", [
                'message' => str_repeat('x', $limit + 1),
                'is_internal' => false,
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('message');
        $this->assertSame($before, TicketMessage::query()->count());
    }

    /**
     * Test update ticket status
     */
    #[Test]
    public function test_update_ticket_status()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'open',
            'priority' => 'high',
        ]);

        $statusData = [
            'status' => 'resolved',
            'resolution_notes' => 'Issue resolved',
        ];

        // Act
        $response = $this->actingAs($this->admin)->patch("/tickets/{$ticket->id}/status", $statusData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => 'resolved',
        ]);
    }

    #[Test]
    public function test_update_ticket_status_rejects_oversized_resolution_notes(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'open',
            'priority' => 'high',
        ]);

        $limit = (int) config('tickets.text_max_chars', 65535);

        $response = $this->actingAs($this->admin)->from("/tickets/{$ticket->id}")
            ->patch("/tickets/{$ticket->id}/status", [
                'status' => 'resolved',
                'resolution_notes' => str_repeat('n', $limit + 1),
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('resolution_notes');
        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
    }

    /**
     * Test assign ticket to agent
     */
    #[Test]
    public function test_assign_ticket_to_agent()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        $assignData = [
            'assigned_to' => $this->agent->id,
        ];

        // Act
        $response = $this->actingAs($this->admin)->patch("/tickets/{$ticket->id}/assign", $assignData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'assigned_to' => $this->agent->id,
        ]);
    }

    /**
     * Test delete ticket
     */
    #[Test]
    public function test_delete_ticket()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        // Act
        $response = $this->actingAs($this->admin)->delete("/tickets/{$ticket->id}");

        // Assert
        $response->assertRedirect();
        $this->assertSoftDeleted('tickets', [
            'id' => $ticket->id,
        ]);
    }
}
