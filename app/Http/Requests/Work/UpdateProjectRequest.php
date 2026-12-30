<?php

namespace App\Http\Requests\Work;

use App\Http\Requests\BaseFormRequest;
use App\Models\Client;
use App\Models\SystemSetting;
use App\Rules\NoMacroOfficeDocument;
use App\Support\ProjectForm;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends BaseFormRequest
{
    /**
     * Authorization is handled by the controller via policies.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $project = $this->route('project');
        // من لا يرى الميزانية لا يغيّرها: نبقي المحفوظة بدل أصفار الفورم
        $budgetInput = $project?->hidesBudgetFrom($this->user())
            ? ($project->budget ?: ['honorarium' => 0])
            : $this->input('budget');
        $budget = is_array($budgetInput) ? $budgetInput : [];
        // الفارغ يصبح صفراً إلا لو كان إجبارياً، فيرفضه التحقق
        $amount = fn (string $key) => blank($budget[$key] ?? null)
            ? (ProjectForm::requiresMoney("budget.$key", $this->user(), $project) ? null : 0.0)
            : (float) $budget[$key];
        $fees = $amount('fees');
        $honorarium = $amount('honorarium');

        $total = (float) $fees + (float) $honorarium;

        $merge = [
            'budget' => array_merge($budget, [
                'fees' => $fees,
                'honorarium' => $honorarium,
                'total' => $total,
            ]),
        ];
        $rr = $this->input('renewal_reminder_date');
        if ($rr === '' || $rr === null) {
            $merge['renewal_reminder_date'] = null;
        }
        $this->merge($merge);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $project = $this->route('project');
        $internalEmployeeRule = Rule::exists('users', 'id')->where(function ($query) {
            $query->whereNull('deleted_at')
                ->where(function ($q) {
                    $q->whereNull('role')
                        ->orWhereNotIn('role', ['client', 'partner']);
                });
        });

        $branchId = $project?->branch_id;
        if ($this->filled('client_id')) {
            $branchId = Client::branchIdForClient((int) $this->input('client_id'));
        }

        $rules = ProjectForm::rules([
            'code' => ['required', 'string', $this->projectCodeUniqueRule($branchId, $project?->id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'work_type' => 'nullable|string|max:255',
            'unit_type' => 'nullable|string|max:255',
            'unit_area' => 'nullable|string|max:255',
            'site_address' => 'nullable|string|max:2048',
            'client_id' => 'nullable|exists:clients,id',
            'status' => 'required|in:planning,in_progress,on_hold,completed,cancelled',
            'cancel_reason' => ['nullable', 'string', 'max:1000', \Illuminate\Validation\Rule::requiredIf(fn () => $this->input('status') === 'cancelled' && $this->route('project')?->status !== 'cancelled')],
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'budget' => 'nullable|array',
            'budget.fees' => 'nullable|numeric|min:0',
            'budget.honorarium' => 'nullable|numeric|min:0',
            'budget.total' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'project_manager_id' => ['nullable', $internalEmployeeRule],
            'team_members' => 'nullable|array',
            'team_members.*' => [$internalEmployeeRule],
            'attachments' => 'nullable|array',
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx', new NoMacroOfficeDocument],
            'renewal_reminder_date' => 'nullable|date',
            'renewal_note' => 'nullable|string|max:2000',
        ], $this->user()?->tenant_id, $project);
        foreach (['budget.fees', 'budget.honorarium'] as $key) {
            $rules[$key][0] = ProjectForm::requiresMoney($key, $this->user(), $project) ? 'required' : 'nullable';
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ProjectForm::messages($this->user()?->tenant_id) + ['cancel_reason.required' => 'سبب إلغاء المشروع مطلوب'];
    }

    private function projectCodeUniqueRule(?int $branchId, ?int $ignoreId = null): \Illuminate\Validation\Rules\Unique
    {
        $rule = Rule::unique('projects', 'code');
        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        if (! SystemSetting::resetFileNumberingPerBranch()) {
            return $rule;
        }

        return $rule->where(function ($query) use ($branchId) {
            if ($branchId === null) {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', $branchId);
            }
        });
    }
}
