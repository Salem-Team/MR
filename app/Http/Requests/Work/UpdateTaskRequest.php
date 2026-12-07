<?php

namespace App\Http\Requests\Work;

use App\Http\Requests\BaseFormRequest;
use App\Models\Project;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends BaseFormRequest
{
    /**
     * Authorization is handled by the controller via policies.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'project_id' => 'required|exists:projects,id',
            'assigned_to' => 'nullable|exists:users,id',
            'priority' => 'required|in:low,medium,high,urgent',
            'status' => 'required|in:todo,in_progress,review,completed,cancelled',
            'start_date' => 'nullable|date',
            // المقارنة فقط عند وجود تاريخ بدء، ويُسمح بمهام اليوم الواحد (نفس منطق الإنشاء)
            'due_date' => $this->filled('start_date')
                ? 'nullable|date|after_or_equal:start_date'
                : 'nullable|date',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $pid = $this->input('project_id');
            $aid = $this->input('assigned_to');
            if ($aid === null || $aid === '') {
                return;
            }
            $project = Project::query()->find($pid);
            if (! $project) {
                return;
            }
            $allowed = $project->assignableUserIdsForTasks();
            if ($allowed === [] || ! in_array((int) $aid, $allowed, true)) {
                $v->errors()->add('assigned_to', 'المسند إليه يجب أن يكون من مدير المشروع أو أحد أعضاء الفريق المضافين على المشروع.');
            }
        });
    }
}
