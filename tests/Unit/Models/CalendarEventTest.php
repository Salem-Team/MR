<?php

namespace Tests\Unit\Models;

use App\Models\CalendarEvent;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: CalendarEvent Model
 *
 * Tests CalendarEvent model functionality, relationships, and business logic
 */
class CalendarEventTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'admin',
        ]);
    }

    #[Test]
    public function test_calendar_event_relationships()
    {
        // Arrange
        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'description' => 'Test Description',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        // Act & Assert
        $this->assertInstanceOf(User::class, $event->user);
        $this->assertEquals($this->user->id, $event->user->id);
    }

    #[Test]
    public function test_calendar_event_type_label()
    {
        // Arrange
        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        // Act & Assert
        $this->assertEquals('اجتماع', $event->type_label);
    }

    #[Test]
    public function test_calendar_event_scopes()
    {
        // Arrange
        $today = Carbon::today();
        $pastEvent = CalendarEvent::create([
            'title' => 'Past Event',
            'type' => 'meeting',
            'start_date' => $today->copy()->subDay(),
            'end_date' => $today->copy()->subDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        $upcomingEvent = CalendarEvent::create([
            'title' => 'Upcoming Event',
            'type' => 'meeting',
            'start_date' => $today->copy()->addDay(),
            'end_date' => $today->copy()->addDay()->addHour(),
            'user_id' => $this->user->id,
        ]);

        // Act & Assert
        $this->assertTrue($pastEvent->is_past);
        $this->assertFalse($pastEvent->is_upcoming);
        $this->assertTrue($upcomingEvent->is_upcoming);
        $this->assertFalse($upcomingEvent->is_past);
    }

    #[Test]
    public function test_calendar_event_for_date_scope()
    {
        // Arrange
        $date = Carbon::today();
        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => $date->copy()->setTime(10, 0),
            'end_date' => $date->copy()->setTime(11, 0),
            'user_id' => $this->user->id,
        ]);

        // Act
        $events = CalendarEvent::forDate($date)->get();

        // Assert
        $this->assertTrue($events->contains($event));
    }

    #[Test]
    public function test_calendar_event_attendees()
    {
        // Arrange
        $attendee1 = User::factory()->create();
        $attendee2 = User::factory()->create();

        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => Carbon::now()->addDay(),
            'end_date' => Carbon::now()->addDay()->addHour(),
            'user_id' => $this->user->id,
            'attendees' => [$attendee1->id, $attendee2->id],
        ]);

        // Act & Assert
        $this->assertIsArray($event->attendees);
        $this->assertCount(2, $event->attendees);
        $this->assertContains($attendee1->id, $event->attendees);
        $this->assertContains($attendee2->id, $event->attendees);
    }

    #[Test]
    public function test_calendar_event_duration()
    {
        // Arrange
        $start = Carbon::now()->addDay()->setTime(10, 0);
        $end = $start->copy()->addHours(2);

        $event = CalendarEvent::create([
            'title' => 'Test Event',
            'type' => 'meeting',
            'start_date' => $start,
            'end_date' => $end,
            'user_id' => $this->user->id,
        ]);

        // Act & Assert
        $this->assertEquals(120, $event->duration); // 2 hours = 120 minutes
    }

    #[Test]
    public function test_calendar_event_is_today()
    {
        // Arrange
        $todayEvent = CalendarEvent::create([
            'title' => 'Today Event',
            'type' => 'meeting',
            'start_date' => Carbon::today()->setTime(10, 0),
            'end_date' => Carbon::today()->setTime(11, 0),
            'user_id' => $this->user->id,
        ]);

        $tomorrowEvent = CalendarEvent::create([
            'title' => 'Tomorrow Event',
            'type' => 'meeting',
            'start_date' => Carbon::tomorrow()->setTime(10, 0),
            'end_date' => Carbon::tomorrow()->setTime(11, 0),
            'user_id' => $this->user->id,
        ]);

        // Act & Assert
        $this->assertTrue($todayEvent->is_today);
        $this->assertFalse($tomorrowEvent->is_today);
    }
}
