<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Pushed when dashboard global cache version bumps for a tenant.
 * Frontend: Echo.private('dashboard.tenant.{key}').listen('.dashboard.stale', ...) then GET /dashboard/updates once.
 */
class DashboardTenantStale implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $tenantKey,
        public int $version,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('dashboard.tenant.'.$this->tenantKey),
        ];
    }

    public function broadcastAs(): string
    {
        return 'dashboard.stale';
    }

    /**
     * @return array{version: int}
     */
    public function broadcastWith(): array
    {
        return [
            'version' => $this->version,
        ];
    }
}
