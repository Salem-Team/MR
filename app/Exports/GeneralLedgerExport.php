<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class GeneralLedgerExport implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = empty($this->data['analysis_label']) ? [] : [['', '', 'التحليل: '.$this->data['analysis_label']]];
        $rows[] = ['', '', 'الرصيد الافتتاحي', '', '', (float) ($this->data['opening_balance'] ?? 0)];
        foreach ($this->data['entries'] ?? [] as $entry) {
            $rows[] = [
                $entry['date'] ?? '',
                $entry['entry_number'] ?? '',
                $entry['description'] ?? '',
                (float) ($entry['debit'] ?? 0),
                (float) ($entry['credit'] ?? 0),
                (float) ($entry['balance'] ?? 0),
            ];
        }
        $rows[] = []; // empty row
        $rows[] = [
            '', '', 'الإجمالي',
            (float) ($this->data['total_debit'] ?? 0),
            (float) ($this->data['total_credit'] ?? 0),
            (float) ($this->data['closing_balance'] ?? 0),
        ];

        return $rows;
    }

    public function headings(): array
    {
        return [
            'التاريخ',
            'رقم القيد',
            'البيان',
            'مدين',
            'دائن',
            'الرصيد',
        ];
    }

    public function title(): string
    {
        return 'دفتر الأستاذ العام';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 14,
            'B' => 18,
            'C' => 40,
            'D' => 14,
            'E' => 14,
            'F' => 14,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                RtlSheet::apply($event->sheet->getDelegate(), [
                    'branded_header' => true,
                    'auto_size' => false,
                ]);
            },
        ];
    }
}
