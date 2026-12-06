<?php

namespace App\Notifications;

use App\Models\RoadmapPhase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class RoadmapPhaseCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(
        public RoadmapPhase $phase,
    ) {
        $this->onQueue('notifications');
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $roadmap = $this->phase->roadmap;
        $url = $roadmap ? route('work.roadmap.show', $roadmap) : null;

        return [
            'type' => 'success',
            'title' => 'تم إكمال المرحلة',
            'message' => $this->phase->name,
            'action_url' => $url,
            'action_label' => 'عرض الخارطة الزمنية',
            'meta' => [
                'roadmap_id' => $this->phase->roadmap_id,
                'phase_id' => $this->phase->id,
                'roadmap_name' => $roadmap?->name,
            ],
            'priority' => 'normal',
            'icon' => 'tabler-flag',
        ];
    }
}
