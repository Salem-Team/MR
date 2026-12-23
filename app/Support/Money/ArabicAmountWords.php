<?php

namespace App\Support\Money;

use NumberFormatter;

/**
 * تفقيط المبالغ بالعربية للمستندات الرسمية (العقود، الفواتير).
 * يعتمد على ICU عبر ext-intl؛ وإن لم تتوفر يعيد نصاً فارغاً فيتجاهله القالب.
 */
final class ArabicAmountWords
{
    /** @var array<string, array{unit: string, fraction: string}> */
    private const CURRENCIES = [
        'EGP' => ['unit' => 'جنيهاً مصرياً', 'fraction' => 'قرشاً'],
        'SAR' => ['unit' => 'ريالاً سعودياً', 'fraction' => 'هللة'],
        'AED' => ['unit' => 'درهماً إماراتياً', 'fraction' => 'فلساً'],
        'KWD' => ['unit' => 'ديناراً كويتياً', 'fraction' => 'فلساً'],
        'QAR' => ['unit' => 'ريالاً قطرياً', 'fraction' => 'درهماً'],
        'USD' => ['unit' => 'دولاراً أمريكياً', 'fraction' => 'سنتاً'],
        'EUR' => ['unit' => 'يورو', 'fraction' => 'سنتاً'],
        'GBP' => ['unit' => 'جنيهاً إسترلينياً', 'fraction' => 'بنساً'],
    ];

    /**
     * مثال: «فقط اثنا عشر ألفاً وأربعمائة وخمسون جنيهاً مصرياً لا غير».
     */
    public static function format(float|int|string|null $amount, ?string $currency = null): string
    {
        if ($amount === null || $amount === '' || ! is_numeric($amount)) {
            return '';
        }

        if (! extension_loaded('intl')) {
            return '';
        }

        $value = round((float) $amount, 2);
        if ($value <= 0) {
            return '';
        }

        $whole = (int) floor($value);
        $fraction = (int) round(($value - $whole) * 100);

        $units = self::CURRENCIES[strtoupper((string) $currency)] ?? ['unit' => (string) $currency, 'fraction' => ''];

        try {
            $spell = new NumberFormatter('ar', NumberFormatter::SPELLOUT);
            $parts = ['فقط', trim((string) $spell->format($whole)), trim($units['unit'])];

            if ($fraction > 0 && $units['fraction'] !== '') {
                $parts[] = 'و'.trim((string) $spell->format($fraction));
                $parts[] = trim($units['fraction']);
            }

            $parts[] = 'لا غير';

            // ICU يكتب المئات منفصلة («ثمانية مائة»)
            $text = strtr(implode(' ', array_filter($parts)), [
                'ثلاثة مائة' => 'ثلاثمائة', 'أربعة مائة' => 'أربعمائة', 'خمسة مائة' => 'خمسمائة', 'ستة مائة' => 'ستمائة',
                'سبعة مائة' => 'سبعمائة', 'ثمانية مائة' => 'ثمانمائة', 'تسعة مائة' => 'تسعمائة',
            ]);

            return preg_replace('/\s+/u', ' ', $text) ?? '';
        } catch (\Throwable) {
            return '';
        }
    }
}
