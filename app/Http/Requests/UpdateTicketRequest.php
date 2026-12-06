<?php

namespace App\Http\Requests;

class UpdateTicketRequest extends BaseFormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        $textMax = (int) config('tickets.text_max_chars', 65535);

        return [
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.$textMax],
            'priority' => ['required', 'in:low,medium,high,urgent'],
            'status' => ['required', 'in:open,pending,resolved,closed'],
            'type' => ['nullable', 'string', 'in:support,bug,feature,inquiry,complaint,general'],
            'category' => ['nullable', 'string', 'max:100'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'resolution_notes' => ['nullable', 'string', 'max:'.$textMax],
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
            'subject.required' => 'موضوع التذكرة مطلوب.',
            'subject.max' => 'يجب ألا يتجاوز موضوع التذكرة 255 حرفاً.',
            'priority.required' => 'أولوية التذكرة مطلوبة.',
            'priority.in' => 'الأولوية المحددة غير صالحة.',
            'status.required' => 'حالة التذكرة مطلوبة.',
            'status.in' => 'حالة التذكرة غير صالحة.',
            'type.in' => 'نوع التذكرة غير صالح.',
            'assigned_to.exists' => 'الوكيل المحدد غير موجود.',
            'client_id.exists' => 'العميل المحدد غير موجود.',
            'description.max' => 'وصف التذكرة طويل جداً (الحد الأقصى :max حرفاً).',
            'resolution_notes.max' => 'ملاحظات الحل طويلة جداً (الحد الأقصى :max حرفاً).',
        ];
    }
}
