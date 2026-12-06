<?php

namespace App\Notifications;

use App\Models\RoadmapTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class RoadmapDeadlineMissedNotification extends Notification implements ShouldQueue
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
        $due = $this->task->due_date?->format('Y-m-d');

        return [
            'type' => 'warning',
            'title' => 'تأخر موعد المهمة',
            'message' => $this->task->name.($due ? " (كان الموعد: {$due})" : ''),
            'action_url' => $url,
            'action_label' => 'عرض الخارطة الزمنية',
            'meta' => [
                'roadmap_id' => $this->task->roadmap_id,
                'task_id' => $this->task->id,
                'due_date' => $due,
            ],
            'priority' => 'high',
            'icon' => 'tabler-alert-triangle',
        ];
    }
}
