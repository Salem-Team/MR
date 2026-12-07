<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreCalendarEventRequest extends BaseFormRequest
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
        if ($this->has('type') && $this->input('type') !== 'meeting') {
            $this->merge(['meeting_type' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => ['required', 'string', Rule::in(['meeting', 'project', 'task', 'reminder', 'holiday', 'other'])],
            'start_date' => ['required', 'date'],
            'meeting_type' => ['nullable', 'string', \App\Models\CrmOption::activeRule('meeting_type', null)],
            'end_date' => ['required', 'date', 'after:start_date'],
            'color' => ['nullable', 'string', 'max:7'],
            'all_day' => ['boolean'],
            'location' => ['nullable', 'string', 'max:255'],
            'attendees' => ['nullable', 'array'],
            'attendees.*' => ['nullable', function ($attribute, $value, $fail) {
                // Allow user IDs (numeric) or client IDs (string starting with 'client_')
                if (! is_numeric($value) && ! (is_string($value) && str_starts_with($value, 'client_'))) {
                    $fail('المشارك المحدد غير صالح.');
                }
            }],
            'notes' => ['nullable', 'string'],
            'is_recurring' => ['boolean'],
            'recurrence_pattern' => ['nullable', 'string', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'recurrence_end_date' => ['nullable', 'date', 'after:start_date'],
            'is_public' => ['boolean'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'عنوان الحدث مطلوب.',
            'title.string' => 'عنوان الحدث يجب أن يكون نصاً.',
            'title.max' => 'عنوان الحدث لا يمكن أن يتجاوز 255 حرفاً.',
            'description.string' => 'وصف الحدث يجب أن يكون نصاً.',
            'type.required' => 'نوع الحدث مطلوب.',
            'type.in' => 'نوع الحدث المحدد غير صالح.',
            'start_date.required' => 'تاريخ البداية مطلوب.',
            'start_date.date' => 'تاريخ البداية يجب أن يكون تاريخاً صالحاً.',
            'end_date.required' => 'تاريخ النهاية مطلوب.',
            'end_date.date' => 'تاريخ النهاية يجب أن يكون تاريخاً صالحاً.',
            'end_date.after' => 'تاريخ النهاية يجب أن يكون بعد تاريخ البداية.',
            'color.max' => 'لون الحدث غير صالح.',
            'all_day.boolean' => 'حقل اليوم الكامل يجب أن يكون true أو false.',
            'location.string' => 'الموقع يجب أن يكون نصاً.',
            'location.max' => 'الموقع لا يمكن أن يتجاوز 255 حرفاً.',
            'attendees.array' => 'المشاركون يجب أن يكونوا مصفوفة.',
            'attendees.*.exists' => 'أحد المشاركين المحددين غير موجود.',
            'notes.string' => 'الملاحظات يجب أن تكون نصاً.',
            'is_recurring.boolean' => 'حقل التكرار يجب أن يكون true أو false.',
            'recurrence_pattern.in' => 'نمط التكرار المحدد غير صالح.',
            'recurrence_end_date.date' => 'تاريخ انتهاء التكرار يجب أن يكون تاريخاً صالحاً.',
            'recurrence_end_date.after' => 'تاريخ انتهاء التكرار يجب أن يكون بعد تاريخ البداية.',
            'is_public.boolean' => 'حقل الحدث العام يجب أن يكون true أو false.',
        ];
    }
}
