<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateClientRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
        $client = $this->route('client');
        $clientId = is_object($client) ? $client->id : $client;

        // حساب بوابة العميل مربوط بالبريد، فلا يُمسح طالما الحساب موجود
        $hasPortalUser = is_object($client) && $client->email
            && \App\Models\User::query()->where('role', 'client')->where('email', strtolower(trim($client->email)))->exists();

        return [
            'branch_id' => ['nullable', 'exists:branches,id'],
            'project_names' => ['nullable', 'array', 'max:50'],
            'project_names.*' => ['string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'activity_type' => ['nullable', 'string', 'max:255'],
            'email' => [$hasPortalUser ? 'required' : 'nullable', 'email', 'max:255', Rule::unique('clients')->ignore($clientId)],
            'phone' => array_filter(['required', 'string', 'max:20', \App\Models\ModuleSetting::get('crm.unique_phone') ? Rule::unique('clients', 'phone')->whereNull('deleted_at')->ignore($clientId) : null]),
            'address' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url', 'max:255'],
            ...\App\Models\Client::contactRules(),
            ...array_map(fn ($r) => ['required', ...array_slice($r, 1)], \App\Models\Client::unitRules()),
            'tax_number' => ['nullable', 'string', 'max:50'],
            'status' => ['required', 'in:active,inactive,pending,prospect'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'follow_up_at' => ['nullable', 'date'],
            'lead_status_id' => ['nullable', 'integer', \App\Models\LeadStatus::activeRule($clientId ? (int) \App\Models\Client::query()->whereKey($clientId)->value('lead_status_id') : null)],
            'lead_sub_status_id' => ['nullable', 'integer', \App\Models\LeadSubStatus::belongsToStageRule($this->has('lead_status_id') ? ($this->integer('lead_status_id') ?: null) : (\App\Models\Client::query()->whereKey($clientId)->value('lead_status_id')))],
            'loss_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => \App\Models\LeadStatus::requiresLossReason($this->has('lead_status_id') ? ($this->integer('lead_status_id') ?: null) : ($clientId ? \App\Models\Client::query()->whereKey($clientId)->value('lead_status_id') : null)))],
            'source' => ['nullable', 'string', \App\Models\CrmOption::activeRule('lead_source', $clientId ? \App\Models\Client::query()->whereKey($clientId)->value('source') : null)],
            'priority' => ['nullable', 'string', \App\Models\CrmOption::activeRule('priority', $clientId ? \App\Models\Client::query()->whereKey($clientId)->value('priority') : null)],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'helper_ids' => ['sometimes', 'array'],
            'helper_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'portal_force_password_change' => ['sometimes', 'boolean'],
            'portal_password' => [
                'nullable',
                'string',
                Password::min(8)->mixedCase()->numbers(),
                'confirmed',
            ],
        ];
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
            'phone.unique' => 'رقم الهاتف مسجل بالفعل لعميل آخر',
            'phone.required' => 'رقم الهاتف مطلوب',
            'unit_type.required' => 'نوع الوحدة مطلوب',
            'unit_location.required' => 'مكان الوحدة مطلوب',
            'unit_finishing.required' => 'حالة الوحدة مطلوبة',
            'unit_area.required' => 'مساحة الوحدة مطلوبة',
            'name.required' => 'اسم العميل مطلوب',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'البريد الإلكتروني غير صحيح',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم بالفعل',
            'status.required' => 'حالة العميل مطلوبة',
            'status.in' => 'حالة العميل غير صحيحة',
            'website.url' => 'الموقع الإلكتروني غير صحيح',
            ...\App\Models\Client::CONTACT_MESSAGES,
        ];
    }
}
