<?php

namespace App\Http\Requests;

class UpdateBankAccountRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account_name' => ['required', 'string', 'max:255'],
            'bank_name' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:255'],
            'swift_code' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3'],
            'balance' => ['nullable', 'numeric', 'min:0'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:active,inactive,closed'],
            'opening_date' => ['required', 'date'],
            'closing_date' => ['nullable', 'date', 'after_or_equal:opening_date'],
            'notes' => ['nullable', 'string'],
            'account_id' => ['nullable', 'exists:chart_of_accounts,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_name.required' => 'اسم الحساب مطلوب',
            'bank_name.required' => 'اسم البنك مطلوب',
            'account_number.required' => 'رقم الحساب مطلوب',
            'currency.required' => 'العملة مطلوبة',
            'opening_date.required' => 'تاريخ الافتتاح مطلوب',
            'opening_date.date' => 'تاريخ الافتتاح يجب أن يكون تاريخاً صالحاً',
            'closing_date.date' => 'تاريخ الإغلاق يجب أن يكون تاريخاً صالحاً',
            'closing_date.after_or_equal' => 'تاريخ الإغلاق يجب أن يكون بعد أو يساوي تاريخ الافتتاح',
        ];
    }
}
