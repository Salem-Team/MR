<?php

namespace App\Services\HR;

use Illuminate\Support\Carbon;
use RuntimeException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use ZipArchive;

/** قراءة السيرة الذاتية داخل الخادم: لا خدمات خارجية، ولا حفظ أو تسجيل للمحتوى. ما ليس مؤكداً لا يُرجَع. */
class CvParserService
{
    private const UNREADABLE = 'تعذرت قراءة الملف. قد يكون تالفاً أو محمياً بكلمة مرور — أدخل البيانات يدوياً.';

    private const NO_TEXT = 'لا يحتوي الملف على نص قابل للقراءة (غالباً صورة ممسوحة ضوئياً) — أدخل البيانات يدوياً.';

    private const MAX_XML_BYTES = 10 * 1024 * 1024;

    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'أبريل' => 4, 'ابريل' => 4, 'إبريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'أغسطس' => 8, 'اغسطس' => 8, 'سبتمبر' => 9, 'أكتوبر' => 10, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12,
    ];

    public function extractText(string $path, string $extension): string
    {
        try {
            $text = strtolower($extension) === 'docx' ? $this->docxText($path) : $this->pdfText($path);
        } catch (\Throwable) {
            // بدون report(): رسالة الخطأ قد تحمل جزءاً من محتوى السيرة
            throw new RuntimeException(self::UNREADABLE);
        }

        if (! mb_check_encoding($text, 'UTF-8') || preg_match_all('/\p{L}/u', $text) < 20) {
            throw new RuntimeException(self::NO_TEXT);
        }

        return $text;
    }

    /** @return array<string, string|int> الحقول المؤكدة فقط، و age إن كُتب السن دون تاريخ ميلاد */
    public function parse(string $text): array
    {
        $text = $this->normalize($text);
        // أرقام وإيميلات المعرّفين ليست للمتقدم
        $own = preg_split('/^\s*(?:references?|المعرفين|المعرفون|المراجع)\s*:?\s*$/imu', $text)[0];

        $fields = array_filter([
            'name' => $this->name($own),
            'phone' => $this->phone($own),
            'email' => preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', $own, $m) ? strtolower($m[0]) : null,
            'date_of_birth' => $this->birthDate($own),
            'experience_years' => $this->experience($own),
            'marital_status' => $this->labelled($own, 'الحال[ةه] (?:الاجتماعي[ةه]|الإجتماعي[ةه])|marital status|social status', [
                'single' => 'single|[أا]عزب|عزباء|[آا]نس[ةه]',
                'married' => 'married|متزوج[ةه]?',
                'divorced' => 'divorced|مطلق[ةه]?',
                'widowed' => 'widow(?:ed|er)?|[أا]رمل[ةه]?',
            ]),
            'gender' => $this->labelled($own, 'النوع|الجنس(?!ي)|gender|sex', [
                'male' => 'male|ذكر',
                'female' => 'female|[أا]نثى|[أا]نثي',
            ]),
        ], fn ($v) => $v !== null);

        if (! isset($fields['date_of_birth']) && preg_match('/(?<!\p{L})(?:age|السن|العمر)\s*[:\-–]?\s*(\d{2})(?!\d)/iu', $own, $m)) {
            $fields['age'] = (int) $m[1];
        }

        return $fields;
    }

    private function docxText(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->locateName('word/document.xml') === false) {
            throw new RuntimeException;
        }

        // البيانات الشخصية كثيراً ما تكون في رأس الصفحة
        $parts = ['word/header1.xml', 'word/header2.xml', 'word/header3.xml', 'word/document.xml'];
        $text = '';
        foreach ($parts as $part) {
            $stat = $zip->statName($part);
            if ($stat === false) {
                continue;
            }
            if ($stat['size'] > self::MAX_XML_BYTES) {
                throw new RuntimeException;
            }
            $xml = preg_replace(['/<\/w:p>|<w:br\b[^>]*>/', '/<w:tab\b[^>]*>/'], ["\n", ' '], (string) $zip->getFromName($part));
            $text .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')."\n";
        }
        $zip->close();

        return $text;
    }

    private function pdfText(string $path): string
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(32 * 1024 * 1024);

        return (new Parser([], $config))->parseFile($path)->getText();
    }

    private function normalize(string $text): string
    {
        // shortcut: بعض ملفات PDF تخزن العربي بترتيب العرض (معكوساً)؛ نعكس السطر كاملاً، ولو لم يكفِ فالحقول تبقى فارغة
        $words = '/الاسم|الخبرة|الحالة|تاريخ|العمل|التعليم|الميلاد/u';
        $reversed = '/مسالا|ةربخلا|ةلاحلا|خيرات|لمعلا|ميلعتلا|داليملا/u';
        $plain = $this->nfkc($text);
        if (preg_match_all($reversed, $plain) > preg_match_all($words, $plain)) {
            $reverse = fn (string $s) => implode('', array_reverse(mb_str_split($s)));
            $text = implode("\n", array_map(
                fn ($line) => preg_replace_callback('/[A-Za-z0-9٠-٩@._+\-\/]{2,}/u', fn ($m) => $reverse($m[0]), $reverse($line)),
                explode("\n", $text),
            ));
            $plain = $this->nfkc($text);
        }

        $plain = strtr($plain, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789')));
        // تشكيل وتطويل وعلامات اتجاه
        $plain = preg_replace('/[\x{064B}-\x{065F}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $plain);

        return preg_replace('/[^\S\n]+/u', ' ', $plain);
    }

    private function nfkc(string $text): string
    {
        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text) : $text;
    }

    private function name(string $text): ?string
    {
        if (preg_match('/^ ?(?:الاسم(?: بالكامل| رباعي)?|full name|name) ?[:\-–] ?(.+)$/imu', $text, $m) && ($name = $this->asName($m[1]))) {
            return $name;
        }

        // أول أسطر السيرة، بشرط أن يبدو اسماً وليس عنواناً أو مسمى وظيفياً
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        foreach (array_slice($lines, 0, 3) as $line) {
            if ($name = $this->asName($line)) {
                return $name;
            }
        }

        return null;
    }

    private function asName(string $line): ?string
    {
        $line = trim($line);
        $notName = '/curriculum|vitae|resume|profile|summary|objective|personal|information|contact|experience|education|skills|engineer|manager|accountant|developer|designer|specialist|senior|junior|cairo|egypt|address|السير[ةه]|الذاتي[ةه]|بيانات|شخصي|معلومات|مهندس|محاسب|مدير|مصمم|خبر[ةه]|الهدف|الوظيف|العنوان|القاهر[ةه]|الجيز[ةه]|مصر|بسم الله/iu';
        if (mb_strlen($line) > 60 || preg_match($notName, $line) || ! preg_match('/^\p{L}[\p{L}\'.\-]*(?: \p{L}[\p{L}\'.\-]*){1,4}$/u', $line)) {
            return null;
        }

        return $line;
    }

    private function phone(string $text): ?string
    {
        $pattern = '/(?<![\d])(?:(?:\+|00)?\(?2\)?[ \-.]?)?\(?0?\)?[ \-.]?\(?1[0125](?:[ \-.()]{0,2}\d){8}(?!\d)/';
        if (! preg_match($pattern, $text, $m)) {
            return null;
        }
        $digits = substr(preg_replace('/\D/', '', $m[0]), -10);

        return '0'.$digits;
    }

    private function birthDate(string $text): ?string
    {
        $label = '(?<!\p{L})(?:date of birth|birth ?date|d\.?o\.?b\.?|born(?: on| in)?|تاريخ الميلاد|تاريخ ميلاد|مواليد)(?!\p{L}) ?[:\-–]?\s*';
        $sep = ' ?[\/\-.] ?';
        if (preg_match("/{$label}(\d{4}){$sep}(\d{1,2}){$sep}(\d{1,2})(?!\d)/iu", $text, $m)) {
            [, $y, $mo, $d] = $m;
        } elseif (preg_match("/{$label}(\d{1,2}){$sep}(\d{1,2}){$sep}(\d{4})(?!\d)/iu", $text, $m)) {
            [, $d, $mo, $y] = $m;
            // يوم/شهر هو المعتاد؛ نقلبه فقط حين لا يصلح غير ذلك
            if ($mo > 12) {
                [$d, $mo] = [$mo, $d];
            }
        } elseif (preg_match("/{$label}(\d{1,2})(?:st|nd|rd|th)?[ \-]?(\p{L}+)\.?,?[ \-]?(\d{4})/iu", $text, $m)) {
            [, $d, $word, $y] = $m;
            $mo = $this->month($word);
        } elseif (preg_match("/{$label}(\p{L}+)\.? (\d{1,2})(?:st|nd|rd|th)?,? ?(\d{4})/iu", $text, $m)) {
            [, $word, $d, $y] = $m;
            $mo = $this->month($word);
        } else {
            return null;
        }

        if (! checkdate((int) $mo, (int) $d, (int) $y)) {
            return null;
        }
        $date = Carbon::createFromDate((int) $y, (int) $mo, (int) $d);

        return $date->age >= 15 && $date->age <= 80 && $date->isPast() ? $date->toDateString() : null;
    }

    private function month(string $word): int
    {
        return self::MONTHS[$word] ?? self::MONTHS[strtolower(substr($word, 0, 3))] ?? 0;
    }

    /** يُقبل فقط رقم صريح مقرون بكلمة الخبرة؛ وإن اختلفت الأرقام فلا شيء */
    private function experience(string $text): ?int
    {
        $patterns = [
            '/(?<![\d.])(\d{1,2}) ?\+? ?(?:years?|yrs?)\.?(?: of)?(?: \p{L}+){0,2}? experience/iu',
            '/(?:years of experience|total experience|experience) ?[:\-–] ?(\d{1,2}) ?\+? ?(?:years?|yrs?)?(?![\d\/.\-])/iu',
            '/(?:سنوات|عدد سنوات) الخبر[ةه] ?[:\-–]?\s*(\d{1,2})(?![\d\/.\-])/u',
            '/خبر[ةه](?: (?:لمدة|مدة|أكثر من|اكثر من))? ?[:\-–]? ?(\d{1,2}) ?\+? ?(?:سنوات|سنة|سنه|عام|أعوام|اعوام)/u',
            '/(?<![\d.])(\d{1,2}) ?\+? ?(?:سنوات|سنة|سنه|عام|أعوام|اعوام)(?: من)?(?: ال)? ?(?:خبر[ةه]|الخبر[ةه])/u',
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text, $m);
            array_push($found, ...array_map('intval', $m[1]));
        }
        $found = array_values(array_unique($found));

        return count($found) === 1 && $found[0] <= 60 ? $found[0] : null;
    }

    /** قيمة مكتوبة بعد عنوانها صراحةً */
    private function labelled(string $text, string $label, array $values): ?string
    {
        foreach ($values as $value => $pattern) {
            if (preg_match("/(?<!\p{L})(?:{$label}) ?[:\-–]?\s*(?:{$pattern})(?!\p{L}|\s*\/)/iu", $text)) {
                return $value;
            }
        }

        return null;
    }
}
