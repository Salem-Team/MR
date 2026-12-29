<?php

namespace App\Services;

use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\ProjectDesignStage;
use App\Models\User;

/** تبويب «التصميم» في صفحة المشروع: بيانات المشروع + ما سُجّل في رحلة العميل (قراءة فقط). */
class ProjectDesignService
{
    /** مرحلة العميل المقابلة (تحدد «خلص») وأنواع مستنداته التي تظهر في البطاقة. */
    private const CLIENT = [
        'design_2d' => ['design2d', ['2d', ClientWorkflowService::LABELS['design2d']]],
        'design_3d' => ['design3d', ['3d', ClientWorkflowService::LABELS['design3d']]],
        'technical_drawings' => [null, []],
        'measurements' => [null, [ClientDocument::INSPECTION_CARD]],
    ];

    public function cards(Project $project, User $user): array
    {
        $stages = ProjectDesignStage::with('assignee:id,name')->where('project_id', $project->id)->get()->keyBy('type');
        $files = ProjectAttachment::where('project_id', $project->id)->whereNotNull('design_type')->latest('id')->get()->groupBy('design_type');

        $client = $project->client;
        if (! $client || ! $user->can('view', $client) || ($user->role === 'client' && (int) $user->resolveLinkedClientId() !== (int) $client->id)) {
            $client = null;
        }
        $documents = collect();
        $done = [];
        if ($client) {
            $hidden = ClientDocument::hiddenTypesFor($user, $client);
            $documents = ClientDocument::where('client_id', $client->id)
                ->whereIn('file_type', array_diff(array_merge(...array_column(self::CLIENT, 1)), $hidden))
                ->latest('id')->get();
            // آخر صف للمرحلة: إعادتها بعد الإنهاء تلغي «خلص»
            $done = ClientAssignment::where('client_id', $client->id)->whereIn('stage', ['design2d', 'design3d'])
                ->orderBy('id')->get(['stage', 'completed_at'])
                ->pluck('completed_at', 'stage')->filter()->keys()->all();
        }

        return collect(ProjectDesignStage::TYPES)->map(function (string $label, string $type) use ($project, $stages, $files, $documents, $done) {
            $row = $stages->get($type);
            [$clientStage, $fileTypes] = self::CLIENT[$type];

            return [
                'type' => $type,
                'label' => $label,
                'status' => $row?->status,
                'effective_status' => $row?->status ?? (in_array($clientStage, $done, true) ? 'done' : 'not_started'),
                'assignee_id' => $row?->assignee_id,
                'assignee' => $row?->assignee?->name,
                'due_date' => $row?->due_date?->toDateString(),
                'files' => $files->get($type, collect())->map(fn (ProjectAttachment $a) => [
                    'id' => $a->id,
                    'name' => $a->original_filename,
                    'size' => $a->formatted_file_size,
                    'view_url' => route('work.projects.attachments.view', ['project' => $project->id, 'attachment' => $a->id]),
                    'download_url' => route('work.projects.attachments.download', ['project' => $project->id, 'attachment' => $a->id]),
                ])->values(),
                'client_files' => $documents->whereIn('file_type', $fileTypes)->map(fn (ClientDocument $d) => [
                    'id' => $d->id,
                    'name' => $d->name ?: $d->original_filename,
                    'size' => $d->formatted_file_size,
                    'view_url' => $d->download_url,
                ])->values(),
            ];
        })->values()->all();
    }
}
