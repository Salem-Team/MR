<?php

namespace App\Notifications;

use App\Models\RoadmapTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class RoadmapTaskCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(
        public RoadmapTask $task,
    ) {
        $this->onQueue('notifications');
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $roadmap = $this->task->roadmap;
        $url = $roadmap ? route('work.roadmap.show', $roadmap) : null;

        return [
            'type' => 'success',
            'title' => 'تم إكمال المهمة',
            'message' => $this->task->name,
            'action_url' => $url,
            'action_label' => 'عرض الخارطة الزمنية',
            'meta' => [
                'roadmap_id' => $this->task->roadmap_id,
                'task_id' => $this->task->id,
                'roadmap_name' => $roadmap?->name,
            ],
            'priority' => 'normal',
            'icon' => 'tabler-check',
        ];
    }
}
