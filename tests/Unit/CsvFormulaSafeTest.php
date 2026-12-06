<?php

namespace Tests\Unit;

use App\Support\Exports\CsvFormulaSafe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CsvFormulaSafeTest extends TestCase
{
    #[Test]
    #[DataProvider('injectionPrefixesProvider')]
    public function neutralize_prefixes_formula_triggers(string $raw): void
    {
        $this->assertSame("'".$raw, CsvFormulaSafe::neutralize($raw));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function injectionPrefixesProvider(): iterable
    {
        yield 'equals' => ['=1+1'];
        yield 'plus' => ['+123'];
        yield 'minus' => ['-2+3'];
        yield 'at' => ['@sum(A1:A2)'];
        yield 'tab' => ["\t=1"];
        yield 'cr' => ["\r=1"];
        yield 'leading_space_then_equals' => ['  =cmd'];
    }

    #[Test]
    public function neutralize_leaves_safe_text_unchanged(): void
    {
        $this->assertSame('عادي ١٢٣', CsvFormulaSafe::neutralize('عادي ١٢٣'));
        $this->assertSame('(1+1)', CsvFormulaSafe::neutralize('(1+1)'));
    }

    #[Test]
    public function quoted_cell_escapes_quotes_and_neutralizes(): void
    {
        $this->assertSame('"a""b"', CsvFormulaSafe::quotedCell('a"b'));
        $this->assertSame('"'."'".'=1+1'.'"', CsvFormulaSafe::quotedCell('=1+1'));
    }
}
