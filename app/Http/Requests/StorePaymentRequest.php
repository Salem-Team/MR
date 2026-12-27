<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StorePaymentRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_advance' => ['sometimes', 'boolean'],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'client_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'in:EGP,USD,EUR,GBP'],
            'payment_method' => ['required', 'in:cash,bank_transfer,instapay,credit_card,cheque,online,custody,other'],
            'custody_id' => ['required_if:payment_method,custody', 'nullable', 'integer', \App\Models\Custody::collectableRule()],
            'payment_date' => ['required', 'date'],
            'status' => ['required', 'in:pending,processing,completed,failed,cancelled,refunded'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'bank_account_id' => ['nullable', Rule::exists('bank_accounts', 'id')->where('status', 'active')],
            'fiscal_period_id' => ['nullable', 'exists:fiscal_periods,id'],
            /** يمنع تكرار تسجيل الدفعة عند إعادة الإرسال (نفس المفتاح لكل محاولة من نفس شاشة الإنشاء). */
            'idempotency_key' => ['nullable', 'string', 'max:128'],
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
            'client_name.required' => 'اسم العميل مطلوب',
            'amount.required' => 'المبلغ مطلوب',
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'payment_method.required' => 'طريقة الدفع مطلوبة',
            'payment_date.required' => 'تاريخ الدفع مطلوب',
            'currency.required' => 'العملة مطلوبة',
        ];
    }
}
