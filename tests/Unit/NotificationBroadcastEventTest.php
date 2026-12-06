<?php

namespace Tests\Unit;

use App\Events\NotificationBroadcastEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NotificationBroadcastEventTest extends TestCase
{
    #[Test]
    public function broadcast_as_is_notification_new_for_echo_listen(): void
    {
        $e = new NotificationBroadcastEvent(42, [
            'type' => 'activity',
            'title' => 'عنوان',
            'message' => 'نص',
            'priority' => 'normal',
            'meta' => [],
        ]);

        $this->assertSame('notification.new', $e->broadcastAs());
        $channels = $e->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertSame(
            [
                'type' => 'activity',
                'title' => 'عنوان',
                'message' => 'نص',
                'priority' => 'normal',
                'meta' => [],
            ],
            $e->broadcastWith()
        );
    }
}
