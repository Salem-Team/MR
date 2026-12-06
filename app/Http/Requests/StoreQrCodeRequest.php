<?php

namespace App\Http\Requests;

class StoreQrCodeRequest extends BaseFormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:2000'],
            'type' => ['required', 'in:text,url,wifi,phone,sms,whatsapp,skype,upi,email,vcard,location'],
            'status' => ['nullable', 'in:active,inactive,expired'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg', 'max:1024'],
            'logo_size' => ['nullable', 'integer', 'min:10', 'max:100'],
            'size' => ['nullable', 'integer', 'min:100', 'max:1000'],
            'margin' => ['nullable', 'integer', 'min:0', 'max:100'],
            'background_color' => ['nullable', 'string', 'regex:/^#[A-Fa-f0-9]{6}$/'],
            'foreground_color' => ['nullable', 'string', 'regex:/^#[A-Fa-f0-9]{6}$/'],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'عنوان رمز QR مطلوب',
            'title.max' => 'عنوان رمز QR يجب أن لا يتجاوز 255 حرف',
            'content.required' => 'محتوى رمز QR مطلوب',
            'content.max' => 'محتوى رمز QR يجب أن لا يتجاوز 2000 حرف',
            'type.required' => 'نوع رمز QR مطلوب',
            'type.in' => 'نوع رمز QR غير صالح',
            'status.in' => 'حالة رمز QR غير صالحة',
            'logo.file' => 'الشعار يجب أن يكون ملف',
            'logo.mimes' => 'الشعار يجب أن يكون من نوع: PNG, JPG, JPEG, SVG',
            'logo.max' => 'حجم الشعار يجب أن لا يتجاوز 1 ميجابايت',
            'logo_size.integer' => 'حجم الشعار يجب أن يكون رقم',
            'logo_size.min' => 'حجم الشعار يجب أن يكون على الأقل 10%',
            'logo_size.max' => 'حجم الشعار يجب أن لا يتجاوز 100%',
            'size.integer' => 'حجم رمز QR يجب أن يكون رقم',
            'size.min' => 'حجم رمز QR يجب أن يكون على الأقل 100 بكسل',
            'size.max' => 'حجم رمز QR يجب أن لا يتجاوز 1000 بكسل',
            'margin.integer' => 'الهامش يجب أن يكون رقم',
            'margin.min' => 'الهامش يجب أن يكون أكبر من أو يساوي صفر',
            'margin.max' => 'الهامش يجب أن لا يتجاوز 100',
            'background_color.regex' => 'لون الخلفية يجب أن يكون بتنسيق HEX صحيح (مثال: #FFFFFF)',
            'foreground_color.regex' => 'لون المقدمة يجب أن يكون بتنسيق HEX صحيح (مثال: #000000)',
            'expires_at.date' => 'تاريخ انتهاء الصلاحية غير صالح',
            'expires_at.after' => 'تاريخ انتهاء الصلاحية يجب أن يكون بعد اليوم',
        ];
    }
}
