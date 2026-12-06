<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class CustodyReportExport implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        foreach ($this->data['custodies'] ?? [] as $c) {
            $rows[] = [
                $c['code'] ?? '',
                $c['employee_name'] ?? '',
                $c['branch_name'] ?? '',
                (float) ($c['amount'] ?? 0),
                (float) ($c['total_expenses'] ?? 0),
                (float) ($c['remaining_amount'] ?? 0),
                $c['status_label'] ?? $c['status'] ?? '',
            ];
        }
        $rows[] = [];
        $rows[] = ['', '', 'الإجمالي', $this->data['total_amount'] ?? 0, $this->data['total_expenses'] ?? 0, $this->data['total_remaining'] ?? 0, ''];

        return $rows;
    }

    public function headings(): array
    {
        return [
            'كود العهدة',
            'الموظف',
            'الفرع',
            'المبلغ',
            'المصروف',
            'المتبقي',
            'الحالة',
        ];
    }

    public function title(): string
    {
        return 'تقرير العهد';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18,
            'B' => 22,
            'C' => 18,
            'D' => 14,
            'E' => 14,
            'F' => 14,
            'G' => 18,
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
