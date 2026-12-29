<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ProjectChatAuthorizationService;
use App\Support\ProjectStages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** إعدادات مراحل المشروع، وتحديد حالة مرحلة في مشروع. */
class ProjectStageController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('SystemSettings/ProjectStages', [
            'stages' => ProjectStages::get($request->user()->tenant_id),
            'defaults' => ProjectStages::normalize([]),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'stages' => ['required', 'array', 'max:20', function ($attribute, $value, $fail) {
                if (! collect($value)->contains(fn ($s) => (bool) ($s['visible'] ?? false))) {
                    $fail('أظهر مرحلة واحدة على الأقل');
                }
            }],
            'stages.*.key' => ['required', 'string', 'distinct', function ($attribute, $value, $fail) {
                if (! isset(ProjectStages::STAGES[$value]) && ! preg_match('/^c_[a-z0-9]{1,30}$/', (string) $value)) {
                    $fail('مفتاح المرحلة غير صحيح');
                }
            }],
            'stages.*.title' => ['required', 'string', 'max:50'],
            'stages.*.visible' => ['required', 'boolean'],
        ], ['stages.*.title.required' => 'اسم المرحلة مطلوب', 'stages.max' => 'أقصى عدد للمراحل 20']);
        ProjectStages::save($request->user()->tenant_id, $data['stages']);

        return back()->with('success', 'تم حفظ مراحل المشروع');
    }

    public function setState(Request $request, Project $project): RedirectResponse
    {
        abort_if($request->user()->role === 'client', 403);
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);
        $data = $request->validate(['stage' => ['required', 'string'], 'state' => ['required', Rule::in(ProjectStages::STATES)]]);

        DB::transaction(function () use ($project, $data) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $done = $project->client_id ? ProjectStages::clientDone([$project->client_id])->get($project->client_id, []) : [];
            $stage = collect(ProjectStages::of($project, $done))->firstWhere('key', $data['stage']);
            if (! ($stage['editable'] ?? false)) {
                throw ValidationException::withMessages(['stage' => 'هذه المرحلة تتحدد تلقائياً أو لم تعد موجودة']);
            }
            $project->stage_states = [...($project->stage_states ?? []), $data['stage'] => $data['state']];
            $project->save();
        });

        return back()->with('success', 'تم تحديث المرحلة');
    }
}
