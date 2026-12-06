<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Background full snapshot rebuild (soft revalidate) — avoids cold spikes when tier TTL expires.
 */
class RevalidateDashboardSnapshotJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $uniqueFor = 60;

    public function __construct(
        public readonly int $userId,
        public readonly string $startYmd,
        public readonly string $endYmd,
    ) {}

    public function uniqueId(): string
    {
        return 'dash-snap-reval:'.$this->userId.':'.md5($this->startYmd.'|'.$this->endYmd);
    }

    public function handle(DashboardService $dashboard): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null) {
            return;
        }

        $request = Request::create('/', 'GET', [
            'start' => $this->startYmd,
            'end' => $this->endYmd,
        ]);

        $dashboard->computeAndStoreDashboardSnapshot($request, $user);
    }
}
