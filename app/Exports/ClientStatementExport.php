<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ClientStatementExport implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        $client = $this->data['client'] ?? [];
        $name = (string) ($client['name'] ?? '');
        $company = (string) ($client['company'] ?? '');
        $titleLine = 'كشف حساب العميل';
        if ($name !== '') {
            $titleLine .= ' — '.$name;
        }
        if ($company !== '') {
            $titleLine .= ' ('.$company.')';
        }

        $rows[] = [$titleLine, '', '', '', '', '', ''];
        $rows[] = [
            'من '.($this->data['start_date'] ?? '').' إلى '.($this->data['end_date'] ?? ''),
            '', '', '', '', '', '',
        ];
        $rows[] = [
            'الرصيد الافتتاحي',
            '',
            '',
            '',
            '',
            '',
            (float) ($this->data['opening_balance'] ?? 0),
        ];
        $rows[] = ['', '', '', '', '', '', ''];
        $rows[] = ['التاريخ', 'النوع', 'المرجع', 'البيان', 'مدين', 'دائن', 'الرصيد'];

        $transactions = $this->data['transactions'] ?? [];
        foreach ($transactions as $t) {
            $rows[] = [
                $t['date'] ?? '',
                $this->typeLabel($t['type'] ?? ''),
                $t['reference'] ?? '',
                $t['description'] ?? '',
                (float) ($t['debit'] ?? 0),
                (float) ($t['credit'] ?? 0),
                (float) ($t['balance'] ?? 0),
            ];
        }

        $rows[] = ['', '', '', '', '', '', ''];
        $rows[] = [
            'إجمالي المدين',
            '',
            '',
            '',
            (float) ($this->data['total_debit'] ?? 0),
            '',
            '',
        ];
        $rows[] = [
            'إجمالي الدائن',
            '',
            '',
            '',
            '',
            (float) ($this->data['total_credit'] ?? 0),
            '',
        ];
        $rows[] = [
            'الرصيد الختامي',
            '',
            '',
            '',
            '',
            '',
            (float) ($this->data['closing_balance'] ?? 0),
        ];

        return $rows;
    }

    public function title(): string
    {
        return 'كشف الحساب';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 14,
            'B' => 12,
            'C' => 16,
            'D' => 40,
            'E' => 14,
            'F' => 14,
            'G' => 16,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                RtlSheet::apply($sheet, [
                    'branded_header' => false,
                    'auto_size' => false,
                ]);

                $sheet->mergeCells('A1:G1');
                $sheet->mergeCells('A2:G2');
                $sheet->mergeCells('A3:F3');

                $primary = ltrim((string) (function_exists('branding') ? branding()->primaryColor() : '#475569'), '#');
                if (strlen($primary) !== 6 || ! ctype_xdigit($primary)) {
                    $primary = '475569';
                }

                $sheet->getStyle('A1:G1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 15, 'name' => 'Arial'],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_RIGHT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => false,
                    ],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(28);

                $sheet->getStyle('A2:G2')->applyFromArray([
                    'font' => ['size' => 11, 'name' => 'Arial', 'color' => ['rgb' => '64748B']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_RIGHT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => false,
                    ],
                ]);
                $sheet->getRowDimension(2)->setRowHeight(22);

                $sheet->getStyle('A3:F3')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11, 'name' => 'Arial'],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_RIGHT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle('G3')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11, 'name' => 'Arial'],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'numberFormat' => ['formatCode' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1],
                ]);

                $headerRow = 5;
                $sheet->getStyle("A{$headerRow}:G{$headerRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial', 'color' => ['rgb' => '0F172A']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E8EEF4'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_RIGHT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getRowDimension($headerRow)->setRowHeight(22);

                $tc = count($this->data['transactions'] ?? []);
                $firstData = 6;
                $lastData = 5 + max(0, $tc);
                if ($lastData >= $firstData) {
                    $sheet->getStyle("E{$firstData}:G{$lastData}")->getNumberFormat()
                        ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                    $sheet->getStyle("E{$firstData}:G{$lastData}")->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_LEFT);
                }

                $summaryFirst = $lastData + 2;
                $summaryLast = $summaryFirst + 2;
                $sheet->getStyle("A{$summaryFirst}:G{$summaryLast}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial'],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F1F5F9'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_RIGHT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle("E{$summaryFirst}:G{$summaryLast}")->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                $sheet->getStyle("E{$summaryFirst}:G{$summaryLast}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT);

                $sheet->mergeCells("A{$summaryFirst}:D{$summaryFirst}");
                $sheet->mergeCells('A'.($summaryFirst + 1).':D'.($summaryFirst + 1));
                $sheet->mergeCells('A'.($summaryFirst + 2).':F'.($summaryFirst + 2));
            },
        ];
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'invoice' => 'فاتورة',
            'payment' => 'مدفوعة',
            'service' => 'رسوم خدمة',
            'credit_note' => 'إشعار ائتمان',
            default => $type,
        };
    }
}
