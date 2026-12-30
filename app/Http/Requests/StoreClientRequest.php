<?php

namespace App\Http\Requests;

use App\Support\ClientForm;
use App\Support\LeadForm;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreClientRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** صفحة «عميل محتمل» ترسل form=lead. @return class-string<ClientForm> */
    private function formSettings(): string
    {
        return $this->input('form') === 'lead' ? LeadForm::class : ClientForm::class;
    }

    protected function prepareForValidation(): void
    {
        $v = $this->input('follow_up_at');
        if ($v === '' || $v === null) {
            $this->merge(['follow_up_at' => null]);
        }
        if (is_array($this->input('project_names'))) {
            $this->merge(['project_names' => array_values(array_unique(array_filter(
                array_map(fn ($n) => is_string($n) ? trim($n) : $n, $this->input('project_names')),
                fn ($n) => $n !== '' && $n !== null,
            )))]);
        }
        $this->mergeNormalizedClientWebsite();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $emailRules = [
            'nullable',
            'email',
            'max:255',
            Rule::unique('clients', 'email'),
        ];
        if ($this->boolean('create_portal_account')) {
            $emailRules[] = Rule::unique('users', 'email')->whereNull('deleted_at');
        }

        return $this->formSettings()::rules([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'project_names' => ['nullable', 'array', 'max:50'],
            'project_names.*' => ['string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'activity_type' => ['nullable', 'string', 'max:255'],
            'email' => $emailRules,
            'phone' => array_filter(['required', 'string', 'max:20', \App\Models\ModuleSetting::get('crm.unique_phone') ? Rule::unique('clients', 'phone')->whereNull('deleted_at') : null]),
            'address' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url', 'max:255'],
            ...\App\Models\Client::contactRules(),
            ...\App\Models\Client::unitRules(),
            'tax_number' => ['nullable', 'string', 'max:50'],
            'status' => ['required', 'in:active,inactive,pending,prospect'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'follow_up_at' => ['nullable', 'date'],
            'lead_status_id' => ['nullable', 'integer', \App\Models\LeadStatus::activeRule()],
            'lead_sub_status_id' => ['nullable', 'integer', \App\Models\LeadSubStatus::belongsToStageRule($this->integer('lead_status_id') ?: null)],
            'loss_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => \App\Models\LeadStatus::requiresLossReason($this->integer('lead_status_id') ?: null))],
            'source' => ['nullable', 'string', \App\Models\CrmOption::activeRule('lead_source')],
            'priority' => ['nullable', 'string', \App\Models\CrmOption::activeRule('priority')],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'helper_ids' => ['sometimes', 'array'],
            'helper_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'pipeline' => ['sometimes', 'boolean'],
            'journey_entry' => ['nullable', Rule::in(array_keys(\App\Services\ClientWorkflowService::ENTRIES)),
                // بدء الرحلة بعد الحفظ يبتلع الخطأ (Client::created)، فالرفض هنا
                function (string $attribute, mixed $value, \Closure $fail) {
                    $stage = \App\Services\ClientWorkflowService::ENTRIES[(string) $value]['stage'] ?? null;
                    if ($stage && empty(\App\Models\WorkflowStage::allFor($this->user()?->tenant_id)[$stage]['active'])) {
                        $fail('مرحلة البداية لهذا الاختيار محذوفة من الرحلة');
                    }
                }],
            'journey_cost_type' => ['nullable', 'required_if:journey_entry,2d3d', Rule::in(array_keys(\App\Services\ClientWorkflowService::COST_TYPES))],
            'create_portal_account' => ['sometimes', 'boolean'],
            'portal_force_password_change' => ['sometimes', 'boolean'],
            'portal_password' => [
                'nullable',
                Rule::requiredIf(fn () => $this->boolean('create_portal_account')),
                'string',
                Password::min(8)->mixedCase()->numbers(),
                'confirmed',
            ],
        ], $this->user()?->tenant_id);
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'loss_reason.required' => 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة',
            'journey_cost_type.required_if' => 'اختر طريقة التسعير',
            'phone.unique' => 'رقم الهاتف مسجل بالفعل لعميل آخر',
            'email.email' => 'البريد الإلكتروني غير صحيح',
            'email.unique' => 'هذا البريد مستخدم بالفعل (عميل أو مستخدم)',
            'status.in' => 'حالة العميل غير صحيحة',
            'website.url' => 'الموقع الإلكتروني غير صحيح',
            ...\App\Models\Client::CONTACT_MESSAGES,
            ...$this->formSettings()::messages($this->user()?->tenant_id),
        ];
    }
}
