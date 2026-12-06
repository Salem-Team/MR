<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreForgotPasswordAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:190'],
            'full_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'preferred_contact_method' => ['nullable', Rule::in(['either', 'phone', 'email'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.max' => 'البريد الإلكتروني طويل جداً.',
            'full_name.max' => 'الاسم طويل جداً.',
            'phone.max' => 'رقم الهاتف طويل جداً.',
            'preferred_contact_method.in' => 'طريقة التواصل المختارة غير صالحة.',
            'notes.max' => 'ملاحظاتك يجب ألا تتجاوز 1000 حرف.',
        ];
    }
}
