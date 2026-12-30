<?php

namespace App\Http\Requests;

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
            'counter_account_id' => ['nullable', \App\Models\Finance\ChartOfAccount::existsActiveInFinanceContextRule()],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'invoice_id' => ['nullable', \App\Models\Finance\Invoice::existsInFinanceContextRule()],
            'client_id' => ['nullable', \App\Models\Client::existsInFinanceContextRule()],
            'client_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'in:EGP,SAR,USD,EUR,GBP'],
            'exchange_rate' => \App\Models\Finance\Payment::exchangeRateRules(),
            'payment_method' => ['required', 'in:cash,bank_transfer,instapay,credit_card,cheque,online,custody,other'],
            'custody_id' => ['required_if:payment_method,custody', 'nullable', 'integer', \App\Models\Custody::collectableRule()],
            'payment_date' => ['required', 'date'],
            'status' => ['required', 'in:pending,processing,completed,failed,cancelled,refunded'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::paymentRules($this->input('payment_method')),
            'fiscal_period_id' => ['nullable', 'exists:fiscal_periods,id'],
            /** يمنع تكرار تسجيل الدفعة عند إعادة الإرسال (نفس المفتاح لكل محاولة من نفس شاشة الإنشاء). */
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /** عميل عليه فواتير غير مسددة: الدفعة بلا فاتورة تُحسب إيراداً مرتين. الدفعة المقدمة التزام، وما حُدد حسابه المقابل قرار المحاسب: لا يُمنعان. */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator) {
            if (! $this->boolean('is_advance') && ! $this->input('cost_center_id')
                && in_array($this->input('status'), ['pending', 'processing', 'completed'], true)
                && \App\Models\Finance\CostCenter::collectionNeedsChoice(
                    $this->input('invoice_id') ? \App\Models\Finance\Invoice::find($this->input('invoice_id')) : null,
                    (int) $this->input('client_id') ?: null,
                )) {
                $validator->errors()->add('cost_center_id', 'للعميل أكثر من مشروع؛ اختر المشروع (مركز التكلفة).');
            }

            $invoiceClient = $this->input('invoice_id') ? \App\Models\Finance\Invoice::whereKey($this->input('invoice_id'))->value('client_id') : null;
            if ($invoiceClient && $this->input('client_id') && (int) $invoiceClient !== (int) $this->input('client_id')) {
                $validator->errors()->add('invoice_id', 'الفاتورة المختارة تخص عميلاً آخر.');
            }

            if (! $this->input('invoice_id') && ! $this->boolean('is_advance') && ! $this->input('counter_account_id') && $this->input('client_id')
                && in_array($this->input('status'), ['pending', 'processing', 'completed'], true)
                && \App\Models\Finance\Invoice::where('client_id', $this->input('client_id'))->whereIn('status', ['sent', 'partially_paid', 'overdue'])->exists()) {
                $validator->errors()->add('invoice_id', 'على هذا العميل فواتير غير مسددة، اختر الفاتورة التي تخصها الدفعة، أو علّمها «دفعة مقدمة»، أو حدد الحساب المقابل.');
            }
        }];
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
            'bank_account_id.required' => 'اختر الحساب البنكي',
            'bank_account_id.in' => 'اختر حساباً بنكياً مربوطاً بدليل الحسابات',
            'amount.required' => 'المبلغ مطلوب',
            'amount.gt' => 'المبلغ يجب أن يكون أكبر من صفر',
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'payment_method.required' => 'طريقة الدفع مطلوبة',
            'payment_date.required' => 'تاريخ الدفع مطلوب',
            'currency.required' => 'العملة مطلوبة',
            'exchange_rate.required' => 'اكتب سعر الصرف: كم جنيهاً للوحدة الواحدة من العملة',
        ];
    }
}
