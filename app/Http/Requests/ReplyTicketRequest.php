<?php

namespace App\Http\Requests;

class ReplyTicketRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        $max = (int) config('tickets.reply_message_max_chars', 65535);

        return [
            'message' => ['required', 'string', 'min:1', 'max:'.$max],
            'is_internal' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'نص الرد مطلوب.',
            'message.min' => 'نص الرد لا يمكن أن يكون فارغاً.',
            'message.max' => 'نص الرد طويل جداً (الحد الأقصى :max حرفاً).',
        ];
    }
}
