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

        return [
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'activity_type' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('clients')->ignore($clientId)],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'settlement_file_number' => ['nullable', 'string', 'max:64'],
            'settlement_legal_entity' => ['nullable', 'string', Rule::in(['جمعيه', 'شركه', 'فردي'])],
            'settlement_ats' => ['nullable', 'string', 'max:100'],
            'settlement_period' => ['nullable', 'string', 'max:64'],
            'settlement_work_code' => ['nullable', 'string', 'max:64'],
            'settlement_qm' => ['nullable', 'string', 'max:64'],
            'settlement_activity' => ['nullable', 'string', 'max:255'],
            'settlement_client_phone' => ['nullable', 'string', 'max:64'],
            'settlement_phone_number' => ['nullable', 'string', 'max:64'],
            'settlement_funder_name' => ['nullable', 'string', 'max:255'],
            'settlement_funder_address' => ['nullable', 'string'],
            'settlement_mailing_address' => ['nullable', 'string'],
            'settlement_declaration_signature' => ['nullable', 'string', 'max:255'],
            'settlement_card_number' => ['nullable', 'string', 'max:64'],
            'status' => ['required', 'in:active,inactive,pending,prospect'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'follow_up_at' => ['nullable', 'date'],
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
            'name.required' => 'اسم العميل مطلوب',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'البريد الإلكتروني غير صحيح',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم بالفعل',
            'status.required' => 'حالة العميل مطلوبة',
            'status.in' => 'حالة العميل غير صحيحة',
            'website.url' => 'الموقع الإلكتروني غير صحيح',
        ];
    }
}
