<?php

namespace App\Http\Requests\Work;

use App\Http\Requests\BaseFormRequest;
use App\Models\Client;
use App\Models\SystemSetting;
use App\Rules\NoMacroOfficeDocument;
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
        $canOptional = $this->user()?->can('work.projects.optional_honorarium') ?? false;

        $feesRaw = $budget['fees'] ?? null;
        $fees = ($feesRaw === null || $feesRaw === '') ? 0.0 : (float) $feesRaw;

        $honRaw = $budget['honorarium'] ?? null;
        if ($honRaw === null || $honRaw === '') {
            $honorarium = $canOptional ? 0.0 : null;
        } else {
            $honorarium = (float) $honRaw;
        }

        $total = $fees + (float) ($honorarium ?? 0);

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
        $canOptional = $this->user()?->can('work.projects.optional_honorarium') ?? false;
        $honorariumRules = $canOptional
            ? ['nullable', 'numeric', 'min:0']
            : ['required', 'numeric', 'min:0'];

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

        return [
            'code' => ['required', 'string', $this->projectCodeUniqueRule($branchId, $project?->id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'client_id' => 'nullable|exists:clients,id',
            'status' => 'required|in:planning,in_progress,on_hold,completed,cancelled',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'budget' => 'nullable|array',
            'budget.fees' => 'nullable|numeric|min:0',
            'budget.honorarium' => $honorariumRules,
            'budget.total' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'project_manager_id' => ['nullable', $internalEmployeeRule],
            'team_members' => 'nullable|array',
            'team_members.*' => [$internalEmployeeRule],
            'attachments' => 'nullable|array',
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx', new NoMacroOfficeDocument],
            'renewal_reminder_date' => 'nullable|date',
            'renewal_note' => 'nullable|string|max:2000',
        ];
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
