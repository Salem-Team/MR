<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\ProjectDesignStage;
use App\Services\ProjectChatAuthorizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectDesignController extends Controller
{
    public function update(Request $request, Project $project, string $type): RedirectResponse
    {
        $this->ensureCanEdit($project);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(ProjectDesignStage::STATUSES)],
            'assignee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $project->tenant_id)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        ProjectDesignStage::updateOrCreate(
            ['project_id' => $project->id, 'type' => $type],
            $data + ['tenant_id' => $project->tenant_id],
        );

        return back()->with('success', 'تم حفظ المرحلة');
    }

    public function upload(Request $request, Project $project, string $type): RedirectResponse
    {
        $this->ensureCanEdit($project);

        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ProjectAttachment::UPLOAD_RULES,
        ], [], ['files' => 'الملفات', 'files.*' => 'المرفوع']);

        $disk = (string) config('security.project_attachments_disk', 'local');
        foreach ($request->file('files') as $file) {
            $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
            ProjectAttachment::create([
                'project_id' => $project->id,
                'design_type' => $type,
                'filename' => $filename,
                'original_filename' => $file->getClientOriginalName(),
                'file_path' => $file->storeAs("project-attachments/{$project->id}", $filename, $disk),
                'disk' => $disk,
                'file_size' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'uploaded_by' => auth()->id(),
            ]);
        }

        return back()->with('success', 'تم رفع الملفات');
    }

    /** نفس شروط تعديل المشروع. */
    private function ensureCanEdit(Project $project): void
    {
        $this->authorize('work.projects.edit');
        abort_if(auth()->user()->role === 'client', 403);
        ProjectChatAuthorizationService::ensureCanAccessProject(auth()->user(), $project);
    }
}
