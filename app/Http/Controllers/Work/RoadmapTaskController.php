<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Roadmap;
use App\Models\RoadmapTask;
use App\Models\User;
use App\Notifications\RoadmapDeadlineMissedNotification;
use App\Notifications\RoadmapTaskCompletedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoadmapTaskController extends Controller
{
    public function store(Request $request, Roadmap $roadmap): RedirectResponse
    {
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'phase_id' => [
                'nullable',
                Rule::exists('roadmap_phases', 'id')->where(fn ($q) => $q->where('roadmap_id', $roadmap->id)),
            ],
            'parent_task_id' => [
                'nullable',
                Rule::exists('roadmap_tasks', 'id')->where(fn ($q) => $q->where('roadmap_id', $roadmap->id)),
            ],
            'task_id' => 'nullable|exists:tasks,id',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:start_date',
            'priority' => 'required|in:low,medium,high,urgent',
            'assignees' => 'nullable|array',
            'assignees.*' => 'exists:users,id',
            'order' => 'nullable|integer',
        ]);

        $validated['roadmap_id'] = $roadmap->id;
        $validated['progress'] = 0;
        $validated['status'] = 'todo';
        $validated['created_by'] = auth()->id();
        $validated['order'] = $validated['order'] ?? $this->getNextOrder($roadmap, $validated['phase_id'] ?? null);

        $task = RoadmapTask::create($validated);

        // إضافة assignees
        if (isset($validated['assignees']) && is_array($validated['assignees'])) {
            foreach ($validated['assignees'] as $userId) {
                $task->assignees()->attach($userId, [
                    'role' => 'primary',
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]);
            }
        }
        // Progress/phase/roadmap cascade handled by RoadmapTask model observers

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم إنشاء المهمة بنجاح');
    }

    public function update(Request $request, Roadmap $roadmap, RoadmapTask $task): RedirectResponse
    {
        abort_unless($task->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:todo,in_progress,review,completed,cancelled',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:start_date',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'assignees' => 'nullable|array',
            'assignees.*' => 'exists:users,id',
            'order' => 'nullable|integer',
        ]);
        // Progress is AUTO-calculated from status/subtasks — never accept manual progress

        $task->update($validated);

        $task->updateStatusFromProgress();

        // Notify on task completed (async, queued)
        if (($validated['status'] ?? null) === 'completed') {
            $task->load(['roadmap.creator', 'assignees']);
            $users = $task->assignees->merge(collect([$task->roadmap?->creator])->filter())->unique('id');
            $prefMeta = ['event' => 'roadmap_task_completed', 'category' => 'roadmap'];
            foreach ($users as $user) {
                if ($user?->id && $user->acceptsInAppNotification($prefMeta)) {
                    $user->notify(new RoadmapTaskCompletedNotification($task));
                }
            }
        }

        // Notify when task is delayed (due_date passed, not completed)
        if ($task->due_date && $task->due_date->isPast() && ! in_array($task->status, ['completed', 'cancelled'], true)) {
            $task->load(['roadmap.creator', 'assignees']);
            $users = $task->assignees->merge(collect([$task->roadmap?->creator])->filter())->unique('id');
            $prefMeta = ['event' => 'roadmap_deadline_missed', 'category' => 'roadmap'];
            foreach ($users as $user) {
                if ($user?->id && $user->acceptsInAppNotification($prefMeta)) {
                    $user->notify(new RoadmapDeadlineMissedNotification($task));
                }
            }
        }

        // تحديث assignees
        if (isset($validated['assignees'])) {
            $task->assignees()->sync([]);
            foreach ($validated['assignees'] as $userId) {
                $task->assignees()->attach($userId, [
                    'role' => 'primary',
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]);
            }
        }
        // Progress and phase/roadmap cascade are handled by RoadmapTask model observers

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم تحديث المهمة بنجاح');
    }

    public function destroy(Roadmap $roadmap, RoadmapTask $task): RedirectResponse
    {
        abort_unless($task->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.delete');
        $task->delete();
        // Phase/roadmap progress cascade handled by RoadmapTask deleted observer

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم حذف المهمة بنجاح');
    }

    public function assign(Request $request, Roadmap $roadmap, RoadmapTask $task): RedirectResponse
    {
        abort_unless($task->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'role' => 'required|in:primary,secondary',
        ]);

        // التحقق من عدم وجود المستخدم مسبقاً
        if (! $task->assignees()->where('user_id', $validated['user_id'])->exists()) {
            $task->assignees()->attach($validated['user_id'], [
                'role' => $validated['role'],
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ]);
        }

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم تعيين المسؤول بنجاح');
    }

    public function unassign(Request $request, Roadmap $roadmap, RoadmapTask $task, User $user): RedirectResponse
    {
        abort_unless($task->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.edit');
        $task->assignees()->detach($user->id);

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم إلغاء تعيين المسؤول بنجاح');
    }

    private function getNextOrder(Roadmap $roadmap, ?int $phaseId): int
    {
        if ($phaseId) {
            return RoadmapTask::where('phase_id', $phaseId)->max('order') + 1;
        }

        return RoadmapTask::where('roadmap_id', $roadmap->id)
            ->whereNull('phase_id')
            ->max('order') + 1;
    }
}
