<?php

namespace Tests\Unit\Models;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: Ticket Model
 *
 * Tests Ticket model functionality, relationships, and business logic
 */
class TicketTest extends TestCase
{
    protected $user;

    protected $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'employee',
        ]);

        $this->agent = User::factory()->create([
            'role' => 'admin',
        ]);
    }

    #[Test]
    public function test_ticket_relationships()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        // Act & Assert
        $this->assertInstanceOf(User::class, $ticket->requester);
        $this->assertEquals($this->user->id, $ticket->requester->id);

        // Test messages relationship
        $message = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $this->user->id,
            'message' => 'Test message',
        ]);

        $this->assertTrue($ticket->messages->contains($message));
    }

    #[Test]
    public function test_ticket_number_generation()
    {
        // Arrange & Act
        $ticket1 = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket 1',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'medium',
        ]);

        $ticket2 = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket 2',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'medium',
        ]);

        // Assert
        $this->assertStringStartsWith('TKT', $ticket1->ticket_number);
        $this->assertStringStartsWith('TKT', $ticket2->ticket_number);
        $this->assertNotEquals($ticket1->ticket_number, $ticket2->ticket_number);
    }

    #[Test]
    public function test_ticket_status_label()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'open',
            'priority' => 'medium',
        ]);

        // Act & Assert
        $this->assertEquals('مفتوحة', $ticket->status_label);
    }

    #[Test]
    public function test_ticket_priority_label()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'urgent',
        ]);

        // Act & Assert
        $this->assertEquals('عاجلة', $ticket->priority_label);
    }

    #[Test]
    public function test_ticket_scopes()
    {
        // Arrange
        $openTicket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Open Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'open',
            'priority' => 'medium',
        ]);

        $resolvedTicket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Resolved Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'resolved',
            'priority' => 'medium',
        ]);

        // Act & Assert
        $this->assertTrue(Ticket::open()->get()->contains($openTicket));
        $this->assertTrue(Ticket::resolved()->get()->contains($resolvedTicket));
        $this->assertFalse(Ticket::open()->get()->contains($resolvedTicket));
    }

    #[Test]
    public function test_ticket_assignment()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'priority' => 'medium',
        ]);

        // Act
        $ticket->assignTo($this->agent->id);

        // Assert
        $this->assertEquals($this->agent->id, $ticket->assigned_to);
        $this->assertInstanceOf(User::class, $ticket->assignedAgent);
    }

    #[Test]
    public function test_ticket_mark_as_resolved()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'open',
            'priority' => 'medium',
        ]);

        // Act
        $ticket->markAsResolved('Issue resolved successfully');

        // Assert
        $this->assertEquals('resolved', $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertEquals('Issue resolved successfully', $ticket->resolution_notes);
    }

    /**
     * Test ticket mark as closed
     */
    #[Test]
    public function test_ticket_mark_as_closed()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'resolved',
            'priority' => 'medium',
        ]);

        // Act
        $ticket->markAsClosed();

        // Assert
        $this->assertEquals('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);
    }

    #[Test]
    public function test_ticket_reopen()
    {
        // Arrange
        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Test Ticket',
            'description' => 'Test Description',
            'requester_id' => $this->user->id,
            'status' => 'closed',
            'priority' => 'medium',
            'resolved_at' => now(),
            'closed_at' => now(),
            'resolution_notes' => 'Test notes',
        ]);

        // Act
        $ticket->reopen();

        // Assert
        $this->assertEquals('open', $ticket->status);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->closed_at);
        $this->assertNull($ticket->resolution_notes);
    }

    #[Test]
    public function test_ticket_search_scope()
    {
        // Arrange
        $ticket1 = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Network Issue',
            'description' => 'Cannot connect to network',
            'requester_id' => $this->user->id,
            'priority' => 'high',
        ]);

        $ticket2 = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'subject' => 'Email Problem',
            'description' => 'Email not working',
            'requester_id' => $this->user->id,
            'priority' => 'medium',
        ]);

        // Act
        $results = Ticket::search('Network')->get();

        // Assert
        $this->assertTrue($results->contains($ticket1));
        $this->assertFalse($results->contains($ticket2));
    }
}
