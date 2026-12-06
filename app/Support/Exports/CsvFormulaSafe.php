<?php

declare(strict_types=1);

namespace App\Support\Exports;

/**
 * Mitigates CSV / spreadsheet formula injection when exports are opened in Excel, LibreOffice, etc.
 *
 * @see https://owasp.org/www-community/attacks/CSV_Injection
 */
final class CsvFormulaSafe
{
    public static function neutralize(string $value): string
    {
        $trim = ltrim($value);
        if ($trim !== '' && preg_match('/^[=+\-@\t\r]/u', $trim)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * RFC 4180 field: escape double quotes and wrap in quotes (row builder style).
     */
    public static function quotedCell(string $value): string
    {
        return '"'.str_replace('"', '""', self::neutralize($value)).'"';
    }
}
