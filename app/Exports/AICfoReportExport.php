<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class AICfoReportExport implements WithEvents, WithMultipleSheets
{
    public function __construct(
        protected array $data
    ) {}

    public function sheets(): array
    {
        $analysis = $this->data['analysis'] ?? [];
        $pl = $this->data['profit_loss'] ?? [];
        $predictions = $this->data['predictions'] ?? [];
        $audit = $this->data['audit'] ?? [];

        return [
            new class($analysis) implements FromArray, WithColumnWidths, WithTitle
            {
                public function __construct(protected array $analysis) {}

                public function array(): array
                {
                    $a = $this->analysis;

                    return [
                        ['التحليل المالي الفوري - AI CFO'],
                        [],
                        ['إجمالي الإيرادات', (float) ($a['total_revenue'] ?? 0)],
                        ['إجمالي المصروفات', (float) ($a['total_expenses'] ?? 0)],
                        ['صافي الربح/الخسارة', (float) ($a['net_profit_loss'] ?? 0)],
                        ['الرصيد النقدي', (float) ($a['cash_balance'] ?? 0)],
                        ['المبالغ المستحقة (فواتير)', (float) ($a['outstanding_payments'] ?? 0)],
                        [],
                        ['عهدة موظفين - إجمالي المصروف', (float) (($a['custody_balances'] ?? [])['total_spent'] ?? 0)],
                        ['عهدة موظفين - المتبقي', (float) (($a['custody_balances'] ?? [])['total_remaining'] ?? 0)],
                        [],
                        ['تاريخ التقرير', $a['as_of'] ?? ''],
                    ];
                }

                public function title(): string
                {
                    return 'التحليل الفوري';
                }

                public function columnWidths(): array
                {
                    return ['A' => 28, 'B' => 18];
                }
            },
            new class($pl) implements FromArray, WithColumnWidths, WithTitle
            {
                public function __construct(protected array $pl) {}

                public function array(): array
                {
                    $rows = [['تحليل الأرباح والخسائر'], []];
                    $rows[] = ['إجمالي الإيرادات', (float) ($this->pl['total_revenue'] ?? 0)];
                    $rows[] = ['إجمالي المصروفات', (float) ($this->pl['total_expenses'] ?? 0)];
                    $rows[] = ['صافي الدخل', (float) ($this->pl['net_income'] ?? 0)];
                    $rows[] = [];
                    $rows[] = ['المصروفات حسب الفئة', '', ''];
                    foreach ($this->pl['expense_by_category'] ?? [] as $item) {
                        $rows[] = [$item['category'] ?? '', (float) ($item['amount'] ?? 0), ''];
                    }
                    $rows[] = [];
                    $rows[] = ['المصروفات حسب الموظف', '', ''];
                    foreach (array_slice($this->pl['expense_by_employee'] ?? [], 0, 20) as $item) {
                        $rows[] = [$item['employee_name'] ?? '', (float) ($item['amount'] ?? 0), ''];
                    }

                    return $rows;
                }

                public function title(): string
                {
                    return 'قائمة الدخل';
                }

                public function columnWidths(): array
                {
                    return ['A' => 35, 'B' => 18, 'C' => 10];
                }
            },
            new class($predictions) implements FromArray, WithColumnWidths, WithTitle
            {
                public function __construct(protected array $predictions) {}

                public function array(): array
                {
                    $p = $this->predictions;

                    return [
                        ['التوقعات المالية'],
                        [],
                        ['الإيرادات المتوقعة (الشهر القادم)', (float) ($p['next_month_expected_revenue'] ?? 0)],
                        ['المصروفات المتوقعة (الشهر القادم)', (float) ($p['next_month_expected_expenses'] ?? 0)],
                        ['صافي الربح المتوقع', (float) ($p['next_month_expected_profit'] ?? 0)],
                        ['اتجاه الإيرادات %', (float) ($p['revenue_trend_pct'] ?? 0)],
                        ['اتجاه المصروفات %', (float) ($p['expense_trend_pct'] ?? 0)],
                        [],
                        ['مبني على آخر '.(int) ($p['based_on_months'] ?? 6).' أشهر'],
                    ];
                }

                public function title(): string
                {
                    return 'التوقعات';
                }

                public function columnWidths(): array
                {
                    return ['A' => 40, 'B' => 18];
                }
            },
            new class($audit) implements FromArray, WithColumnWidths, WithTitle
            {
                public function __construct(protected array $audit) {}

                public function array(): array
                {
                    $rows = [['نتائج المراجعة المالية التلقائية'], []];
                    $rows[] = ['النوع', 'الخطورة', 'البيان', 'المرجع'];
                    foreach ($this->audit['findings'] ?? [] as $f) {
                        $rows[] = [
                            $f['type'] ?? '',
                            $f['severity'] ?? '',
                            $f['message'] ?? '',
                            ($f['reference_type'] ?? '').($f['reference_id'] ? ' #'.$f['reference_id'] : ''),
                        ];
                    }
                    if (empty($this->audit['findings'])) {
                        $rows[] = ['لا توجد ملاحظات حرجة', '', '', ''];
                    }

                    return $rows;
                }

                public function title(): string
                {
                    return 'المراجعة';
                }

                public function columnWidths(): array
                {
                    return ['A' => 22, 'B' => 12, 'C' => 45, 'D' => 18];
                }
            },
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $sheet->freezePane('A2');
                $sheet->getDefaultRowDimension()->setRowHeight(22);

                $highestRow = max(1, (int) $sheet->getHighestRow());
                $highestColumn = $sheet->getHighestColumn();
                $fullRange = 'A1:'.$highestColumn.$highestRow;

                $primary = strtoupper(ltrim((string) (function_exists('branding') ? branding()->primaryColor() : '#475569'), '#'));
                if (strlen($primary) !== 6 || ! ctype_xdigit($primary)) {
                    $primary = '475569';
                }

                $sheet->getStyle($fullRange)->getFont()->setName('Arial')->setSize(11);
                $sheet->getStyle($fullRange)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                $sheet->mergeCells('A1:'.$highestColumn.'1');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FF'.$primary);
                $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE8F0FE');
                $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                if ($highestRow >= 2) {
                    $bodyRange = 'A2:'.$highestColumn.$highestRow;
                    $sheet->getStyle($bodyRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFE5E7EB');
                }
            },
        ];
    }
}
