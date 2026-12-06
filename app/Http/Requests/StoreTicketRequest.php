<?php

namespace App\Http\Requests;

class StoreTicketRequest extends BaseFormRequest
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
            'description' => ['required', 'string', 'min:1', 'max:'.$textMax],
            'priority' => ['required', 'in:low,medium,high,urgent'],
            'type' => ['nullable', 'string', 'in:support,bug,feature,inquiry,complaint,general'],
            'category' => ['nullable', 'string', 'max:100'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'client_id' => ['nullable', 'exists:clients,id'],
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
            'description.required' => 'وصف التذكرة مطلوب.',
            'description.max' => 'وصف التذكرة طويل جداً (الحد الأقصى :max حرفاً).',
            'priority.required' => 'أولوية التذكرة مطلوبة.',
            'priority.in' => 'الأولوية المحددة غير صالحة.',
            'type.in' => 'نوع التذكرة غير صالح.',
            'assigned_to.exists' => 'الوكيل المحدد غير موجود.',
            'client_id.exists' => 'العميل المحدد غير موجود.',
        ];
    }
}
