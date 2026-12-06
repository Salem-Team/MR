<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money\ArabicAmountWords;
use App\Support\Pdf\PdfExportHelper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * تنظيم النصوص القانونية وتفقيط المبالغ في مستندات العقود.
 */
final class ContractDocumentTextTest extends TestCase
{
    #[Test]
    public function legal_blocks_detect_headings_bullets_and_numbers(): void
    {
        $blocks = PdfExportHelper::legalTextBlocks(
            "أولاً: التعريفات\nيشار للمكتب بالطرف الأول.\n\n• التزام أول\n1. التزام مرقّم\n---\nفقرة ختامية."
        );

        $types = array_column($blocks, 'type');

        $this->assertSame(['heading', 'paragraph', 'bullet', 'numbered', 'divider', 'paragraph'], $types);
        $this->assertSame('التزام أول', $blocks[2]['text']);
        $this->assertSame('1', $blocks[3]['marker']);
    }

    #[Test]
    public function legal_blocks_are_empty_for_blank_text(): void
    {
        $this->assertSame([], PdfExportHelper::legalTextBlocks(null));
        $this->assertSame([], PdfExportHelper::legalTextBlocks("  \n \n"));
    }

    #[Test]
    public function long_paragraph_is_not_treated_as_heading(): void
    {
        $long = str_repeat('نص طويل جداً لا يصلح أن يكون عنوان بند ', 5).':';

        $blocks = PdfExportHelper::legalTextBlocks($long);

        $this->assertSame('paragraph', $blocks[0]['type']);
    }

    #[Test]
    public function amount_is_spelled_out_in_arabic_with_currency(): void
    {
        if (! extension_loaded('intl')) {
            $this->markTestSkipped('intl غير مثبّتة في هذه البيئة.');
        }

        $words = ArabicAmountWords::format(1250.5, 'EGP');

        $this->assertStringStartsWith('فقط', $words);
        $this->assertStringContainsString('جنيهاً مصرياً', $words);
        $this->assertStringContainsString('قرشاً', $words);
        $this->assertStringEndsWith('لا غير', $words);
    }

    #[Test]
    public function amount_words_are_empty_for_missing_or_zero_values(): void
    {
        $this->assertSame('', ArabicAmountWords::format(null, 'EGP'));
        $this->assertSame('', ArabicAmountWords::format(0, 'EGP'));
        $this->assertSame('', ArabicAmountWords::format('غير رقمي', 'EGP'));
    }
}
