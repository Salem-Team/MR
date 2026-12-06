<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Rejects macro-enabled / macro-template Office uploads (common malware vector) by extension and MIME hint.
 */
final class NoMacroOfficeDocument implements ValidationRule
{
    /** @var list<string> */
    private const MACRO_EXTENSIONS = [
        'docm', 'dotm', 'xlsm', 'xltm', 'pptm', 'potm', 'ppsm', 'sldm',
    ];

    /** @var list<string> */
    private const MACRO_MIME_SUBSTRINGS = [
        'macroenabled',
        'macro-enabled',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $ext = strtolower(pathinfo($value->getClientOriginalName(), PATHINFO_EXTENSION));
        if (in_array($ext, self::MACRO_EXTENSIONS, true)) {
            $fail('Macro-enabled Office documents are not allowed.');

            return;
        }

        $mime = strtolower((string) $value->getMimeType());
        foreach (self::MACRO_MIME_SUBSTRINGS as $needle) {
            if (str_contains($mime, $needle)) {
                $fail('Macro-enabled Office documents are not allowed.');

                return;
            }
        }
    }
}
