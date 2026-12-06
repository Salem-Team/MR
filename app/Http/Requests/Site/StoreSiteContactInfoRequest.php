<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\BaseFormRequest;
use App\Models\SiteContactInfo;
use Illuminate\Validation\Rule;

class StoreSiteContactInfoRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isBranch = $this->input('type') === SiteContactInfo::TYPE_BRANCH;
        $contactInfoId = $this->route('site_contact_info')?->id
            ?? $this->route('site_contact_info');

        return [
            'type' => ['required', 'string', Rule::in(array_keys(SiteContactInfo::types()))],
            'label' => ['nullable', 'string', 'max:120'],
            'value' => ['required', 'string', 'max:2000'],
            'value_extra' => ['nullable', 'string', 'max:2000'],
            'slug' => [
                $isBranch ? 'nullable' : 'nullable',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('site_contact_infos', 'slug')->ignore($contactInfoId),
            ],
            'locality' => [$isBranch ? 'nullable' : 'nullable', 'string', 'max:120'],
            'governorate' => [$isBranch ? 'nullable' : 'nullable', 'string', 'max:120'],
            'telephone' => [$isBranch ? 'nullable' : 'nullable', 'string', 'max:40'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');
        if (is_string($slug)) {
            $slug = strtolower(trim($slug));
            $this->merge(['slug' => $slug === '' ? null : $slug]);
        }

        foreach (['locality', 'governorate', 'telephone', 'label', 'value_extra'] as $field) {
            $val = $this->input($field);
            if (is_string($val) && trim($val) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->input('type') !== SiteContactInfo::TYPE_BRANCH) {
            $this->merge([
                'slug' => null,
                'locality' => null,
                'governorate' => null,
                'telephone' => null,
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'type.required' => 'نوع عنصر التواصل مطلوب.',
            'value.required' => 'قيمة عنصر التواصل مطلوبة.',
            'slug.regex' => 'رابط الفرع يجب أن يكون بالإنجليزية الصغيرة مع شرطات فقط (مثال: faisal-giza).',
            'slug.unique' => 'رابط الفرع مستخدم بالفعل.',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'type' => 'نوع عنصر التواصل',
            'value' => 'قيمة عنصر التواصل',
            'value_extra' => 'قيمة إضافية',
            'slug' => 'رابط الفرع',
            'locality' => 'المنطقة',
            'governorate' => 'المحافظة',
            'telephone' => 'هاتف الفرع',
            'sort_order' => 'ترتيب العرض',
            'is_active' => 'حالة الظهور',
        ]);
    }
}
