<?php

namespace App\Http\Requests;

class UpdateExpenseRequest extends BaseFormRequest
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
            // الفئة المحفوظة تبقى صالحة ولو تغيرت المقايسة بعدها
            'category' => ['required', 'string', 'max:255', ...($this->input('category') === $this->route('expense')?->category
                ? [] : [\App\Models\Project::boqCategoryRule($this->input('project_id'))])],
            'description' => ['required', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'in:EGP,USD,EUR,GBP'],
            'exchange_rate' => \App\Models\Finance\Expense::exchangeRateRules(),
            'expense_date' => ['required', 'date'],
            'status' => ['required', 'in:draft,pending,approved,rejected,paid', \App\Models\Finance\Expense::approvalRule($this->route('expense'))],
            'receipt_number' => ['nullable', 'string', 'max:255'],
            'receipt_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'account_id' => ['nullable', 'exists:chart_of_accounts,id,deleted_at,NULL', \App\Models\Finance\Expense::projectAccountRule($this->input('project_id'))],
            'analysis_id' => ['nullable', 'integer', \App\Models\Finance\AccountAnalysis::ruleFor($this->input('account_id'))],
            'bank_account_id' => ['nullable', \App\Models\Finance\BankAccount::existsInFinanceContextRule()],
            'payment_method' => \App\Models\Finance\Expense::paymentMethodRules($this->input('status'), $this->input('supplier_id')),
            // عبر الموديل: نطاق الشركة نفسه الذي تعرضه القائمة
            'supplier_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) {
                if (! \App\Models\Supplier::whereKey($value)->exists()) {
                    $fail('المورد المحدد غير موجود');
                }
            }],
            'project_id' => ['nullable', 'exists:projects,id'],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'department_id' => ['nullable', 'exists:departments,id'],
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
            'category.required' => 'فئة المصروف مطلوبة',
            'payment_method.required' => 'طريقة الدفع مطلوبة عند الصرف',
            'description.required' => 'وصف المصروف مطلوب',
            'amount.required' => 'المبلغ مطلوب',
            'amount.gt' => 'المبلغ يجب أن يكون أكبر من صفر',
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'expense_date.required' => 'تاريخ المصروف مطلوب',
            'currency.required' => 'العملة مطلوبة',
            'exchange_rate.required' => 'اكتب سعر الصرف: كم جنيهاً للوحدة الواحدة من العملة',
        ];
    }
}
