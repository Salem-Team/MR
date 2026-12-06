<?php

declare(strict_types=1);

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * RTL layout + Arabic-friendly alignment for Maatwebsite Excel exports.
 */
final class RtlSheet
{
    /**
     * @param  array{
     *     branded_header?: bool,
     *     auto_size?: bool,
     * }  $options
     */
    public static function apply(Worksheet $sheet, array $options = []): void
    {
        $brandedHeader = (bool) ($options['branded_header'] ?? false);
        $autoSize = (bool) ($options['auto_size'] ?? true);

        $sheet->setRightToLeft(true);

        $highestRow = max(1, (int) $sheet->getHighestRow());
        $highestColumn = $sheet->getHighestColumn();
        if ($highestColumn === '') {
            return;
        }

        $primary = ltrim((string) (function_exists('branding') ? branding()->primaryColor() : '#475569'), '#');
        if (strlen($primary) !== 6 || ! ctype_xdigit($primary)) {
            $primary = '475569';
        }

        $body = [
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_RIGHT,
                'vertical' => Alignment::VERTICAL_TOP,
                'wrapText' => true,
            ],
            'font' => ['name' => 'Calibri', 'size' => 11],
        ];

        $startDataRow = 1;
        if ($brandedHeader && $highestRow >= 1) {
            $sheet->getStyle('A1:'.$highestColumn.'1')->applyFromArray([
                'font' => [
                    'bold' => true,
                    'size' => 11,
                    'name' => 'Calibri',
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $primary],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_RIGHT,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ]);
            $startDataRow = 2;
        }

        if ($highestRow >= $startDataRow) {
            $sheet->getStyle('A'.$startDataRow.':'.$highestColumn.$highestRow)->applyFromArray($body);
        }

        if ($autoSize) {
            $max = Coordinate::columnIndexFromString($highestColumn);
            for ($i = 1; $i <= $max; $i++) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
            }
        }
    }
}
