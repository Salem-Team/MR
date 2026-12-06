<?php

declare(strict_types=1);

namespace Tests\Unit\Rules;

use App\Rules\NoMacroOfficeDocument;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NoMacroOfficeDocumentTest extends TestCase
{
    #[Test]
    public function rejects_macro_enabled_extension(): void
    {
        $file = UploadedFile::fake()->create('sheet.xlsm', 50);
        $failed = false;
        (new NoMacroOfficeDocument)->validate('f', $file, function () use (&$failed): void {
            $failed = true;
        });
        $this->assertTrue($failed);
    }

    #[Test]
    public function allows_pdf(): void
    {
        $file = UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf');
        $failed = false;
        (new NoMacroOfficeDocument)->validate('f', $file, function () use (&$failed): void {
            $failed = true;
        });
        $this->assertFalse($failed);
    }
}
