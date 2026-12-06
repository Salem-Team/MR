<?php

namespace Tests\Unit;

use App\Support\Exports\CsvExporter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CsvExporterTest extends TestCase
{
    #[Test]
    public function build_prefixes_formula_like_cells_for_spreadsheet_safety(): void
    {
        $csv = CsvExporter::build(['col_a', 'col_b'], [
            ['ok', '=1+1'],
            ['plain', '+123'],
        ]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringNotContainsString(',=1+1', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'+123", $csv);
    }

    #[Test]
    public function build_quotes_cells_that_contain_ascii_commas(): void
    {
        // U+060C (Arabic comma) is not the CSV delimiter; only ASCII ',' triggers quoting here.
        $csv = CsvExporter::build(['note'], [['مرحبا, العالم']]);

        $this->assertStringContainsString('"مرحبا, العالم"', $csv);
    }

    #[Test]
    public function build_quotes_cells_that_contain_double_quotes(): void
    {
        $csv = CsvExporter::build(['q'], [['say "hi"']]);

        $this->assertStringContainsString('"say ""hi"""', $csv);
    }
}
