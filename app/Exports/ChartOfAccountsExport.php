<?php

namespace App\Exports;

use App\Exports\Concerns\RtlSheet;
use App\Imports\ChartOfAccountsImport;
use App\Models\Branch;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Services\Finance\ReportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/** الدليل بترتيب الشجرة وبأعمدة الاستيراد نفسها، وبعدها أعمدة الأرصدة للعرض فقط. */
class ChartOfAccountsExport implements WithMultipleSheets
{
    /** @var Collection<int, ChartOfAccount> */
    private Collection $accounts;

    private array $balances;

    /** @var array<int, int> عمق كل حساب في الشجرة */
    private array $depths = [];

    public function __construct(ReportService $reports)
    {
        $all = ChartOfAccount::orderBy('account_code')->get()->keyBy('id');
        // حساب أبوه محذوف أو من نوع آخر يظهر كرئيسي، كما في الشاشة
        $children = $all->groupBy(fn ($a) => $all->get($a->parent_account_id)?->account_type === $a->account_type ? $a->parent_account_id : 0);
        $this->accounts = collect();
        $walk = function (int $id, int $depth) use (&$walk, $children) {
            foreach ($children->get($id, []) as $account) {
                $this->accounts->push($account);
                $this->depths[$account->id] = $depth;
                $walk($account->id, $depth + 1);
            }
        };
        $walk(0, 0);
        $this->accounts = $this->accounts->sortBy(fn ($a) => array_search($a->account_type, ChartOfAccount::TYPES, true))->values();
        $this->balances = $reports->accountBalances();
    }

    public function sheets(): array
    {
        $codes = $this->accounts->pluck('account_code', 'id');
        $branches = Branch::pluck('name', 'id');
        $label = fn (string $field, $value) => ChartOfAccount::LABELS[$field][is_bool($value) ? (int) $value : $value] ?? '';
        $accounts = $this->accounts->map(fn (ChartOfAccount $a) => [
            ...array_map(fn (string $field) => match ($field) {
                'parent_code' => $codes[$a->parent_account_id] ?? '',
                'branch' => $branches[$a->branch_id] ?? '',
                'opening_balance' => (float) $a->opening_balance,
                default => isset(ChartOfAccount::LABELS[$field]) ? $label($field, $a->{$field}) : (string) $a->{$field},
            }, array_keys(ChartOfAccountsImport::COLUMNS)),
            ...$this->sides($a),
        ]);
        $analyses = AccountAnalysis::with('parent')->whereIn('account_id', $codes->keys())->get()
            ->map(fn ($x) => [$codes[$x->account_id], $x->parent?->name ?? $x->name, $x->parent ? $x->name : ''])
            ->sortBy([[0, 'asc'], [1, 'asc'], [2, 'asc']])->values();

        return [
            $this->sheet('دليل الحسابات', [[...array_values(ChartOfAccountsImport::COLUMNS), 'مدين (للعرض)', 'دائن (للعرض)'], ...$accounts]),
            $this->sheet('التحليلات', [array_values(ChartOfAccountsImport::ANALYSIS_COLUMNS), ...$analyses]),
        ];
    }

    /** @return array{columns: array, rows: array} */
    public function pdf(): array
    {
        $format = fn (float $v) => $v ? number_format($v, 2) : '';
        $sides = $this->accounts->map(fn ($a) => $this->sides($a));

        return [
            'columns' => ['رقم الحساب', 'اسم الحساب', 'النوع', 'مدين', 'دائن'],
            'rows' => [
                ...$this->accounts->map(fn ($a, $i) => [
                    $a->account_code, str_repeat('— ', $this->depths[$a->id]).$a->account_name, $a->account_type_label, ...array_map($format, $sides[$i]),
                ]),
                ['الإجمالي', '', '', number_format($sides->sum(0), 2), number_format($sides->sum(1), 2)],
            ],
        ];
    }

    /** رصيد الحساب نفسه في طرفه، بلا ما تحته حتى لا يتكرر في الجمع. */
    private function sides(ChartOfAccount $account): array
    {
        $balance = $this->balances[$account->id]['balance'] ?? 0.0;
        $net = in_array($account->account_type, ['assets', 'expenses'], true) ? $balance : -$balance;

        return [max($net, 0.0), max(-$net, 0.0)];
    }

    /** النص يُكتب نصاً: كود يبدأ بصفر لا يفقده، واسم يبدأ بـ = لا يصبح معادلة. */
    private function sheet(string $title, array $rows): object
    {
        return new class($title, $rows) extends StringValueBinder implements FromArray, WithCustomValueBinder, WithEvents, WithTitle
        {
            public function __construct(private string $title, private array $rows)
            {
                $this->setNumericConversion(false);
            }

            public function array(): array
            {
                return $this->rows;
            }

            public function title(): string
            {
                return $this->title;
            }

            public function registerEvents(): array
            {
                return [AfterSheet::class => function (AfterSheet $event): void {
                    RtlSheet::apply($event->sheet->getDelegate(), ['branded_header' => true, 'auto_size' => true]);
                    $event->sheet->getDelegate()->freezePane('A2');
                }];
            }
        };
    }
}
