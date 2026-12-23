<?php

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

if (! function_exists('csp_nonce')) {
    /**
     * Get the CSP nonce for the current request (for script-src and style-src).
     * Set by SecurityHeaders middleware before the response is built.
     */
    function csp_nonce(): string
    {
        $request = app()->has('request') ? request() : null;
        if (! $request instanceof Request) {
            return '';
        }

        return (string) $request->attributes->get('csp_nonce', '');
    }
}

if (! function_exists('vite_global_stylesheet_href')) {
    /**
     * رابط ملف الـ CSS الشامل من البناء (مفتاح manifest "style.css").
     * مع cssCodeSplit:false يضع Vite الأنماط في مدخل منفصل عن resources/js/main.js،
     * ووسوم @vite لا تُصدِر &lt;link&gt; له → الصفحة تظهر بلا تنسيق حتى يُحمَّل هذا الملف.
     * عند تشغيل npm run dev يوجد public/hot فيُهمل الرابط (الأنماط تُحقن عبر Vite).
     */
    function vite_global_stylesheet_href(): ?string
    {
        if (is_file(public_path('hot'))) {
            return null;
        }

        if (! is_file(public_path('build/manifest.json'))) {
            return null;
        }

        $raw = @file_get_contents(public_path('build/manifest.json'));
        if ($raw === false) {
            return null;
        }

        $manifest = json_decode($raw, true);
        if (! is_array($manifest)) {
            return null;
        }

        $file = $manifest['style.css']['file'] ?? null;
        if (! is_string($file) || $file === '') {
            return null;
        }

        $relative = str_replace('\\', '/', $file);
        if (! is_file(public_path('build/'.$relative))) {
            return null;
        }

        return asset('build/'.$relative);
    }
}

if (! function_exists('validation_short_messages')) {
    /**
     * رسائل تحقق قصيرة موحدة (نفس BaseFormRequest) لاستخدامها مع Request::validateForm و validate_array.
     *
     * @return array<string, string>
     */
    function validation_short_messages(): array
    {
        $m = trans('validation.short_messages');

        return is_array($m) ? $m : [];
    }
}

if (! function_exists('validation_attribute_labels')) {
    /**
     * تسميات الحقول الموحدة لعرض :attribute في رسائل التحقق.
     *
     * @return array<string, string>
     */
    function validation_attribute_labels(): array
    {
        $a = trans('validation.attributes');

        return is_array($a) ? $a : [];
    }
}

if (! function_exists('validate_array')) {
    /**
     * تحقق من مصفوفة مع دمج رسائل/تسميات موحدة (Fortify و Validator::make بدون Request).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     * @return array<string, mixed>
     */
    function validate_array(array $data, array $rules, array $messages = [], array $attributes = []): array
    {
        return Validator::make(
            $data,
            $rules,
            array_merge(validation_short_messages(), $messages),
            array_merge(validation_attribute_labels(), $attributes)
        )->validate();
    }
}

if (! function_exists('validator_merged')) {
    /**
     * مثيل Validator بدمج الرسائل القصيرة — للحالات التي تتطلب ->fails() أو ->errors() يدويًا.
     */
    function validator_merged(array $data, array $rules, array $messages = [], array $attributes = []): \Illuminate\Validation\Validator
    {
        return Validator::make(
            $data,
            $rules,
            array_merge(validation_short_messages(), $messages),
            array_merge(validation_attribute_labels(), $attributes)
        );
    }
}

if (! function_exists('validate_array_bag')) {
    /**
     * مثل validate_array مع حزمة أخطاء (Fortify updateProfileInformation وغيرها).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     */
    function validate_array_bag(string $bag, array $data, array $rules, array $messages = [], array $attributes = []): void
    {
        Validator::make(
            $data,
            $rules,
            array_merge(validation_short_messages(), $messages),
            array_merge(validation_attribute_labels(), $attributes)
        )->validateWithBag($bag);
    }
}

if (! function_exists('system_date')) {
    /**
     * System-wide date format: YYYY/M/D (e.g. 2020/2/2).
     */
    function system_date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $d = $value instanceof CarbonInterface ? $value : \Carbon\Carbon::parse((string) $value);

            return $d->year.'/'.$d->month.'/'.$d->day;
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}

if (! function_exists('system_time_12')) {
    /**
     * System-wide time format: hh:mm ص/م.
     */
    function system_time_12(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $d = $value instanceof CarbonInterface ? $value : \Carbon\Carbon::parse((string) $value);

            return $d->locale('ar')->isoFormat('hh:mm A');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}

if (! function_exists('system_datetime')) {
    /**
     * System-wide datetime format: YYYY/M/D hh:mm ص/م.
     */
    function system_datetime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $d = $value instanceof CarbonInterface ? $value : \Carbon\Carbon::parse((string) $value);
            // JSON يحوّل تواريخ الموديلات إلى UTC (…Z)؛ العرض بتوقيت النظام
            $d = $d->copy()->setTimezone(config('app.timezone'));

            return system_date($d).' '.system_time_12($d);
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}

if (! function_exists('system_format_payload_dates')) {
    /**
     * Recursively normalize ISO/date-like strings in payload to system datetime/date format.
     */
    function system_format_payload_dates(mixed $data, bool $keepDateOnly = false): mixed
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[$k] = system_format_payload_dates($v, $keepDateOnly);
            }

            return $out;
        }

        if (! is_string($data)) {
            return $data;
        }

        // ISO or "Y-m-d H:i:s" / "Y-m-d H:i"
        if (preg_match('/^\d{4}-\d{2}-\d{2}T/', $data) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $data)) {
            return system_datetime($data);
        }

        // Date only (kept as Y-m-d for Inertia props: <input type="date"> shows blank otherwise)
        if (! $keepDateOnly && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return system_date($data);
        }

        return $data;
    }
}

if (! function_exists('branding')) {
    /**
     * Central white-label branding (ROOTK / BRAND_* / branding/*.json / platform_brands).
     */
    function branding(): \App\Services\Branding\BrandingService
    {
        return app(\App\Services\Branding\BrandingService::class);
    }
}
