<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class BaseFormRequest extends FormRequest
{
    /**
     * Default short validation messages used across form requests.
     * Child requests can override or extend by defining messages().
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return trans('validation.short_messages');
    }

    /**
     * Human-friendly field labels shared across modules.
     * Child requests can still define their own attributes().
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('validation.attributes');
    }

    /**
     * Normalize client website: empty string to null; host-only values get https:// so `url` validation passes.
     */
    protected function mergeNormalizedClientWebsite(): void
    {
        foreach (['website', 'facebook', 'instagram'] as $field) {
            $value = $this->input($field);
            if (! is_string($value)) {
                continue;
            }
            $w = trim($value);
            if ($w !== '' && ! preg_match('#^https?://#i', $w)) {
                $w = 'https://'.ltrim($w, '/');
            }
            $this->merge([$field => $w === '' ? null : $w]);
        }
    }
}
