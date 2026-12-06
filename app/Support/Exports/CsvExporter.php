<?php

namespace App\Support\Exports;

use Illuminate\Http\Response;

class CsvExporter
{
    public static function build(array $headers, array $rows): string
    {
        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM for Arabic support
        $csv .= self::row($headers);

        foreach ($rows as $row) {
            $csv .= self::row($row);
        }

        return $csv;
    }

    public static function buildWithSections(array $sections): string
    {
        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM for Arabic support

        foreach ($sections as $section) {
            $title = $section['title'] ?? '';
            if ($title !== '') {
                $csv .= self::row([$title]);
            }

            $headers = $section['headers'] ?? [];
            if (! empty($headers)) {
                $csv .= self::row($headers);
            }

            $rows = $section['rows'] ?? [];
            foreach ($rows as $row) {
                $csv .= self::row($row);
            }

            $csv .= "\n";
        }

        return $csv;
    }

    public static function downloadResponse(string $filename, string $content, string $contentType = 'text/csv; charset=UTF-8'): Response
    {
        return response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private static function row(array $row): string
    {
        $escaped = array_map([self::class, 'escapeValue'], $row);

        return implode(',', $escaped)."\n";
    }

    private static function escapeValue($value): string
    {
        if ($value === null) {
            $value = '';
        }

        if ($value instanceof \DateTimeInterface) {
            $value = system_datetime($value);
        }

        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        $value = CsvFormulaSafe::neutralize((string) $value);
        $escaped = str_replace('"', '""', $value);

        if (str_contains($escaped, ',') || str_contains($escaped, '"') || str_contains($escaped, "\n") || str_contains($escaped, "\r")) {
            return '"'.$escaped.'"';
        }

        return $escaped;
    }
}
