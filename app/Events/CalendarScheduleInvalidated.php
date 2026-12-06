<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signals calendar subscribers to refresh (integrated + native events changed).
 * Frontend: Echo.private('calendar.tenant.{tenantKey}').listen('.calendar.updated', () => router.reload(...))
 */
class CalendarScheduleInvalidated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $queue = 'broadcasts';

    public function __construct(
        public int|string $tenantKey,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('calendar.tenant.'.$this->tenantKey),
        ];
    }

    public function broadcastAs(): string
    {
        return 'calendar.updated';
    }

    public function broadcastWith(): array
    {
        return ['at' => now()->toIso8601String()];
    }
}
