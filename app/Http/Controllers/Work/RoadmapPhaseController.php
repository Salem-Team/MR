<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Roadmap;
use App\Models\RoadmapPhase;
use App\Notifications\RoadmapPhaseCompletedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RoadmapPhaseController extends Controller
{
    public function store(Request $request, Roadmap $roadmap): RedirectResponse
    {
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_date' => 'required|date',
            'order' => 'nullable|integer',
        ]);

        $validated['roadmap_id'] = $roadmap->id;
        $validated['progress'] = 0;
        $validated['status'] = 'pending';
        $validated['order'] = $validated['order'] ?? $roadmap->phases()->max('order') + 1;

        RoadmapPhase::create($validated);

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم إنشاء المرحلة بنجاح');
    }

    public function update(Request $request, Roadmap $roadmap, RoadmapPhase $phase): RedirectResponse
    {
        abort_unless($phase->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_date' => 'required|date',
            'status' => 'nullable|in:pending,in_progress,completed,cancelled',
            'order' => 'nullable|integer',
        ]);
        // Progress is AUTO-calculated from tasks — never accept manual progress

        $phase->update($validated);

        $phase->progress = $phase->calculateProgress();
        $phase->updateStatusFromProgress();
        $phase->saveQuietly();

        $roadmap->progress = $roadmap->calculateProgress();
        $roadmap->updateStatusFromProgress();
        $roadmap->saveQuietly();

        // Notify when phase is completed (async, queued)
        if ($phase->progress >= 100 && $phase->status === 'completed') {
            $roadmap->load('creator');
            $prefMeta = ['event' => 'roadmap_phase_completed', 'category' => 'roadmap'];
            if ($roadmap->creator?->id && $roadmap->creator->acceptsInAppNotification($prefMeta)) {
                $roadmap->creator->notify(new RoadmapPhaseCompletedNotification($phase));
            }
        }

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم تحديث المرحلة بنجاح');
    }

    public function destroy(Roadmap $roadmap, RoadmapPhase $phase): RedirectResponse
    {
        abort_unless($phase->roadmap_id === $roadmap->id, 404);
        $this->authorize('work.roadmap.edit');
        $phase->delete();

        $roadmap->progress = $roadmap->calculateProgress();
        $roadmap->updateStatusFromProgress();
        $roadmap->saveQuietly();

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم حذف المرحلة بنجاح');
    }
}
