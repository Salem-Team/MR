<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class CashFlowExport implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    public function __construct(
        protected array $data
    ) {}

    public function array(): array
    {
        $rows = [];
        $rows[] = ['قائمة التدفقات النقدية', '', ''];
        $rows[] = ['من '.($this->data['start_date'] ?? '').' إلى '.($this->data['end_date'] ?? ''), '', ''];
        $rows[] = ['', '', ''];

        $rows[] = ['الرصيد الافتتاحي', '', (float) ($this->data['opening_balance'] ?? 0)];
        $rows[] = ['', '', ''];

        $rows[] = ['أنشطة التشغيل', '', ''];
        $rows[] = ['صافي الدخل', '', (float) ($this->data['operating_activities']['net_income'] ?? 0)];
        $rows[] = ['صافي التدفقات التشغيلية', '', (float) ($this->data['operating_activities']['net'] ?? 0)];
        $rows[] = ['', '', ''];

        $rows[] = ['أنشطة الاستثمار', '', ''];
        $rows[] = ['المشتريات', '', (float) ($this->data['investing_activities']['purchases'] ?? 0)];
        $rows[] = ['المبيعات', '', (float) ($this->data['investing_activities']['sales'] ?? 0)];
        $rows[] = ['صافي التدفقات الاستثمارية', '', (float) ($this->data['investing_activities']['net'] ?? 0)];
        $rows[] = ['', '', ''];

        $rows[] = ['أنشطة التمويل', '', ''];
        $rows[] = ['القروض', '', (float) ($this->data['financing_activities']['loans'] ?? 0)];
        $rows[] = ['السداد', '', (float) ($this->data['financing_activities']['repayments'] ?? 0)];
        $rows[] = ['حقوق الملكية', '', (float) ($this->data['financing_activities']['equity'] ?? 0)];
        $rows[] = ['صافي التدفقات التمويلية', '', (float) ($this->data['financing_activities']['net'] ?? 0)];
        $rows[] = ['', '', ''];

        $rows[] = ['صافي الأنشطة الأخرى', '', (float) ($this->data['other_activities']['net'] ?? 0)];
        $rows[] = ['صافي التغير في النقدية', '', (float) ($this->data['net_change'] ?? 0)];
        $rows[] = ['الرصيد الختامي', '', (float) ($this->data['closing_balance'] ?? 0)];

        return $rows;
    }

    public function title(): string
    {
        return 'التدفق النقدي';
    }

    public function columnWidths(): array
    {
        return ['A' => 35, 'B' => 10, 'C' => 18];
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
