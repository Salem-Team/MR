<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class TrialBalanceExport implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        foreach ($this->data['accounts'] ?? [] as $account) {
            $rows[] = [
                $account['account_code'] ?? '',
                $account['account_name'] ?? '',
                $account['account_type'] ?? '',
                (float) ($account['opening_balance'] ?? 0),
                (float) ($account['debit_balance'] ?? 0),
                (float) ($account['credit_balance'] ?? 0),
                (float) ($account['net_balance'] ?? 0),
            ];
        }
        $rows[] = []; // empty row
        $rows[] = ['', '', 'الإجمالي', '', $this->data['total_debit'] ?? 0, $this->data['total_credit'] ?? 0, ''];

        return $rows;
    }

    public function headings(): array
    {
        return [
            'كود الحساب',
            'اسم الحساب',
            'نوع الحساب',
            'الرصيد الافتتاحي',
            'مدين',
            'دائن',
            'الرصيد',
        ];
    }

    public function title(): string
    {
        return 'ميزان المراجعة';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 14,
            'B' => 30,
            'C' => 14,
            'D' => 14,
            'E' => 14,
            'F' => 14,
            'G' => 14,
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
