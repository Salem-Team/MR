<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class BalanceSheetExport implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        $rows[] = ['الأصول'];
        foreach ($this->data['assets']['current'] ?? [] as $a) {
            $rows[] = [$a['account_code'] ?? '', $a['account_name'] ?? '', (float) ($a['net_balance'] ?? 0)];
        }
        foreach ($this->data['assets']['fixed'] ?? [] as $a) {
            $rows[] = [$a['account_code'] ?? '', $a['account_name'] ?? '', (float) ($a['net_balance'] ?? 0)];
        }
        $rows[] = ['', 'إجمالي الأصول', (float) ($this->data['assets']['total'] ?? 0)];
        $rows[] = [];

        $rows[] = ['الخصوم'];
        foreach ($this->data['liabilities']['current'] ?? [] as $a) {
            $rows[] = [$a['account_code'] ?? '', $a['account_name'] ?? '', (float) ($a['net_balance'] ?? 0)];
        }
        $rows[] = ['', 'إجمالي الخصوم', (float) ($this->data['liabilities']['total'] ?? 0)];
        $rows[] = [];

        $rows[] = ['حقوق الملكية'];
        foreach ($this->data['equity']['accounts'] ?? [] as $a) {
            $rows[] = [$a['account_code'] ?? '', $a['account_name'] ?? '', (float) ($a['net_balance'] ?? 0)];
        }
        $rows[] = ['', 'أرباح محتجزة', (float) ($this->data['equity']['retained_earnings'] ?? 0)];
        $rows[] = ['', 'إجمالي حقوق الملكية', (float) ($this->data['equity']['total'] ?? 0)];
        $rows[] = [];
        $rows[] = ['', 'إجمالي الخصوم وحقوق الملكية', (float) ($this->data['total_liabilities_equity'] ?? 0)];

        return $rows;
    }

    public function title(): string
    {
        return 'الميزانية العمومية';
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
                    'branded_header' => false,
                    'auto_size' => false,
                ]);
            },
        ];
    }
}
