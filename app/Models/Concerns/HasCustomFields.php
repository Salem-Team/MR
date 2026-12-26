<?php

namespace App\Models\Concerns;

/** قيم الحقول الإضافية من إعدادات الفورم (عمود custom_fields). */
trait HasCustomFields
{
    /** تُدمج مع المحفوظ: قيم الحقول المخفية أو المحذوفة من الفورم لا تُمسح عند التعديل. */
    public function setCustomFieldsAttribute(?array $value): void
    {
        $this->attributes['custom_fields'] = json_encode([...($this->custom_fields ?? []), ...($value ?? [])], JSON_UNESCAPED_UNICODE);
    }
}
