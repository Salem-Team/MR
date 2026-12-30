<?php

namespace App\Http\Requests;

class StoreInvoiceRequest extends BaseFormRequest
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
            'is_tax_invoice' => ['boolean', fn ($attribute, $value, $fail) => $value && ! \App\Support\TaxInvoice::configured()
                ? $fail('أكمل اسم المنشأة ورقمها الضريبي في إعدادات الفاتورة الضريبية أولاً') : null],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'client_id' => ['nullable', \App\Models\Client::existsInFinanceContextRule()],
            'client_name' => ['required', 'string', 'max:255'],
            'client_email' => ['nullable', 'email', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:20'],
            'client_address' => ['nullable', 'string', 'max:1000'],
            'client_tax_number' => ['nullable', 'string', 'max:50', ...($this->boolean('is_tax_invoice') ? ['regex:'.\App\Support\TaxInvoice::VAT_PATTERN] : [])],
            'client_commercial_register' => ['nullable', 'string', 'max:50'],
            'retention_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'contract_id' => ['nullable', 'exists:contracts,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.details' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.rate' => ['required', 'numeric', 'min:0'],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'in:EGP,SAR,USD,EUR,GBP'],
            'exchange_rate' => \App\Models\Finance\Invoice::exchangeRateRules(),
            'status' => ['required', 'in:draft,sent,paid,partially_paid,overdue,cancelled'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'fiscal_period_id' => ['nullable', 'exists:fiscal_periods,id'],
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
            'client_tax_number.regex' => 'الرقم الضريبي للعميل 15 رقماً يبدأ بـ 3 وينتهي بـ 3',
            'items.required' => 'يجب إضافة عنصر واحد على الأقل',
            'items.min' => 'يجب إضافة عنصر واحد على الأقل',
            'items.*.description.required' => 'وصف العنصر مطلوب',
            'items.*.quantity.required' => 'الكمية مطلوبة',
            'items.*.rate.required' => 'السعر مطلوب',
            'currency.required' => 'العملة مطلوبة',
            'exchange_rate.required' => 'اكتب سعر الصرف: كم جنيهاً للوحدة الواحدة من العملة',
            'invoice_date.required' => 'تاريخ الفاتورة مطلوب',
            'due_date.after_or_equal' => 'تاريخ الاستحقاق يجب أن يكون بعد أو يساوي تاريخ الفاتورة',
        ];
    }
}
