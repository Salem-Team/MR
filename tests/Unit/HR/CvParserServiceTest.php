<?php

namespace Tests\Unit\HR;

use App\Services\HR\CvParserService;
use Tests\TestCase;

class CvParserServiceTest extends TestCase
{
    public function test_parses_arabic_cv(): void
    {
        $fields = (new CvParserService)->parse(<<<'CV'
            السيرة الذاتية
            محمد أحمد عبد الله
            الموبايل: ٠١٠ ١٢٣٤ ٥٦٧٨
            البريد: Mohamed.Test@example.com
            تاريخ الميلاد: ١٥/٣/١٩٩٠
            الحالة الاجتماعية: متزوج
            النوع: ذكر
            الجنسية: مصري
            خبرة 7 سنوات في المقاولات
            المعرفين
            سعيد: 01111111111
            CV);

        $this->assertSame([
            'name' => 'محمد أحمد عبد الله', 'phone' => '01012345678', 'email' => 'mohamed.test@example.com',
            'date_of_birth' => '1990-03-15', 'experience_years' => 7, 'marital_status' => 'married', 'gender' => 'male',
        ], $fields);
    }

    public function test_parses_english_cv(): void
    {
        $fields = (new CvParserService)->parse("Curriculum Vitae\nSara Ali Hassan\nSenior Accountant\n+20 (10) 9876-5432\nDate of Birth: 2 April 1995\nGender: Female\nMarital Status: Single\n5+ years of accounting experience\n");

        $this->assertSame([
            'name' => 'Sara Ali Hassan', 'phone' => '01098765432', 'date_of_birth' => '1995-04-02',
            'experience_years' => 5, 'marital_status' => 'single', 'gender' => 'female',
        ], $fields);
    }

    public function test_uncertain_values_stay_empty(): void
    {
        $fields = (new CvParserService)->parse("Site Engineer\nFatma works on a single project since 12/05/2015\nAge: 29\nGender: Male / Female\n3 years experience in design\n8 years experience total\nLandline 0223456789\n");

        $this->assertSame(['age' => 29], $fields);
    }

    public function test_reads_arabic_stored_in_visual_order(): void
    {
        $reverse = fn (string $s) => implode('', array_reverse(mb_str_split($s)));
        $fields = (new CvParserService)->parse($reverse('الاسم: منى سمير')."\n".$reverse('تاريخ الميلاد')."\n".$reverse('الخبرة'));

        $this->assertSame('منى سمير', $fields['name']);
    }
}
