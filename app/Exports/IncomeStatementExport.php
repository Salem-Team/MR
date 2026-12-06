<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class IncomeStatementExport implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        $rows[] = ['الإيرادات', '', ''];
        foreach ($this->data['revenue']['items'] ?? [] as $item) {
            $rows[] = [
                $item['account_code'] ?? '',
                $item['account_name'] ?? '',
                (float) ($item['amount'] ?? 0),
            ];
        }
        $rows[] = ['', 'إجمالي الإيرادات', (float) ($this->data['revenue']['total'] ?? 0)];
        $rows[] = ['', '', ''];

        $rows[] = ['المصروفات', '', ''];
        foreach ($this->data['expenses']['items'] ?? [] as $item) {
            $rows[] = [
                $item['account_code'] ?? '',
                $item['account_name'] ?? '',
                (float) ($item['amount'] ?? 0),
            ];
        }
        $rows[] = ['', 'إجمالي المصروفات', (float) ($this->data['expenses']['total'] ?? 0)];
        $rows[] = ['', '', ''];
        $rows[] = ['', 'صافي الدخل', (float) ($this->data['net_income'] ?? 0)];

        return $rows;
    }

    public function headings(): array
    {
        return ['كود الحساب', 'البيان', 'المبلغ'];
    }

    public function title(): string
    {
        return 'قائمة الدخل';
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 35, 'C' => 16];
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
