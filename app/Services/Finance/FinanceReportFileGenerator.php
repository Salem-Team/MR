<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Exceptions\FinanceReportEmptyExportException;
use App\Exports\BalanceSheetExport;
use App\Exports\CashFlowExport;
use App\Exports\ClientStatementExport;
use App\Exports\GeneralLedgerExport;
use App\Exports\IncomeStatementExport;
use App\Exports\TrialBalanceExport;
use App\Models\Finance\FiscalPeriod;
use App\Support\Pdf\PdfExportHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * توليد ملف PDF/XLSX لتقارير المالية — نفس المنطق للطابور وللتحميل الفوري (HTTP).
 */
final class FinanceReportFileGenerator
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    /**
     * فحص سريع قبل الطابور أو التحميل — يتجنب جدولة ملف فارغ.
     *
     * @param  array<string, mixed>  $params
     */
    public function wouldGenerateEmptyFile(array $params): bool
    {
        $ctx = $this->loadExportDataset($params);

        return FinanceReportExportEmptyChecker::isEmpty($ctx['reportType'], $ctx['data']);
    }

    /**
     * @param  array<string, mixed>  $params  نفس بنية ‎ExportReportJob::$params‎
     * @return array{path: string|null, filename: string}
     */
    public function generateFromParams(array $params): array
    {
        $ctx = $this->loadExportDataset($params);
        $reportType = $ctx['reportType'];
        $data = $ctx['data'];
        $period = $ctx['period'];
        $startDate = $ctx['startDate'];
        $endDate = $ctx['endDate'];
        $date = $ctx['date'];
        $accountId = $ctx['accountId'];
        $clientId = $ctx['clientId'];
        $format = $ctx['format'];

        if (FinanceReportExportEmptyChecker::isEmpty($reportType, $data)) {
            throw FinanceReportEmptyExportException::make();
        }

        $periodSuffix = '';
        if ($startDate && $endDate) {
            $periodSuffix = '_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d');
        } elseif ($period) {
            $periodSuffix = '_'.$period->start_date->format('Y-m-d').'_'.$period->end_date->format('Y-m-d');
        } elseif ($date) {
            $periodSuffix = '_'.$date->format('Y-m-d');
        }

        $filename = match ($reportType) {
            'trial-balance' => 'trial_balance'.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            'general-ledger' => 'general_ledger_'.$accountId.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            'income-statement' => 'income_statement'.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            'balance-sheet' => 'balance_sheet'.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            'cash-flow' => 'cash_flow'.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            'client-statement' => 'client_statement_'.($clientId ?: '').$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
            default => 'report'.$periodSuffix.($format === 'xlsx' ? '.xlsx' : '.pdf'),
        };

        $name = Str::uuid().($format === 'xlsx' ? '.xlsx' : '.pdf');
        $relativePath = 'exports/'.$name;

        if ($format === 'xlsx') {
            $export = match ($reportType) {
                'trial-balance' => new TrialBalanceExport($data),
                'general-ledger' => new GeneralLedgerExport($data),
                'income-statement' => new IncomeStatementExport($data),
                'balance-sheet' => new BalanceSheetExport($data),
                'cash-flow' => new CashFlowExport($data),
                'client-statement' => $data ? new ClientStatementExport($data) : null,
                default => new IncomeStatementExport($data),
            };
            if ($export) {
                Excel::store($export, $relativePath, 'local', \Maatwebsite\Excel\Excel::XLSX);
            }
        } else {
            $reportTitles = [
                'trial-balance' => 'ميزان المراجعة',
                'general-ledger' => 'دفتر الأستاذ العام',
                'balance-sheet' => 'الميزانية العمومية',
                'income-statement' => 'قائمة الدخل',
                'cash-flow' => 'قائمة التدفقات النقدية',
                'client-statement' => 'كشف حساب العميل',
                'expense-report' => 'تقرير المصروفات',
                'project-profitability' => 'ربحية المشاريع',
                'accounts-receivable' => 'الذمم المدينة',
                'accounts-payable' => 'الذمم الدائنة',
            ];
            $reportTitleLabel = $reportTitles[$reportType] ?? 'تقرير مالي';
            $reshapeNestedStrings = $reportType !== 'client-statement';
            $pdf = PdfExportHelper::generatePdf('reports.finance-report-pdf', [
                'data' => $data,
                'reportType' => $reportType,
                'reportTitle' => $reportTitleLabel,
                'period' => $period,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'date' => $date,
                'filters' => $params,
            ], 'a4', 'portrait', $reshapeNestedStrings);
            $fullPath = Storage::disk('local')->path($relativePath);
            $pdf->save($fullPath);
        }

        $fullPath = Storage::disk('local')->path($relativePath);

        return ['path' => is_file($fullPath) ? $fullPath : null, 'filename' => $filename];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{
     *     reportType: string,
     *     format: string,
     *     data: mixed,
     *     period: ?FiscalPeriod,
     *     startDate: ?Carbon,
     *     endDate: ?Carbon,
     *     date: ?Carbon,
     *     accountId: int,
     *     clientId: int
     * }
     */
    private function loadExportDataset(array $params): array
    {
        $period = null;
        $startDate = null;
        $endDate = null;
        $date = null;
        $clientId = (int) ($params['client_id'] ?? 0);
        $reportType = $params['report_type'] ?? 'income-statement';
        $format = $params['format'] ?? 'xlsx';

        if ($reportType === 'client-statement'
            && ! empty($params['start_date'])
            && ! empty($params['end_date'])
        ) {
            $startDate = Carbon::parse($params['start_date']);
            $endDate = Carbon::parse($params['end_date']);
        } elseif (! empty($params['period_id'])) {
            $period = FiscalPeriod::find($params['period_id']);
        } elseif (! empty($params['start_date']) && ! empty($params['end_date'])) {
            $startDate = Carbon::parse($params['start_date']);
            $endDate = Carbon::parse($params['end_date']);
        } else {
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }
        if (! empty($params['date'])) {
            $date = Carbon::parse($params['date']);
        }

        $accountId = (int) ($params['account_id'] ?? 0);

        $data = match ($reportType) {
            'trial-balance' => $this->reportService->getTrialBalance($period, $startDate, $endDate),
            'general-ledger' => $accountId > 0
                ? $this->reportService->getGeneralLedger($accountId, $period, $startDate, $endDate, (int) ($params['analysis_id'] ?? 0) ?: null)
                : null,
            'balance-sheet' => $this->reportService->getBalanceSheet($period, $date),
            'income-statement' => $this->reportService->getIncomeStatement($period, $startDate, $endDate),
            'cash-flow' => $this->reportService->getCashFlow($period, $startDate, $endDate),
            'client-statement' => $clientId > 0 ? $this->reportService->getClientStatement($clientId, $startDate, $endDate) : null,
            'expense-report' => $this->reportService->getExpenseReport(
                $period,
                $startDate,
                $endDate,
                $params['project_id'] ?? null,
                $params['department_id'] ?? null
            ),
            'project-profitability' => $this->reportService->getProjectProfitability(
                $period,
                $startDate,
                $endDate,
                isset($params['project_id']) && $params['project_id'] !== '' ? (int) $params['project_id'] : null,
            ),
            'accounts-receivable' => $this->reportService->getAccountsReceivableAging($date ?? now()),
            'accounts-payable' => $this->reportService->getAccountsPayableAging($date ?? now()),
            default => $this->reportService->getIncomeStatement($period, $startDate, $endDate),
        };

        return [
            'reportType' => $reportType,
            'format' => $format,
            'data' => $data,
            'period' => $period,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'date' => $date,
            'accountId' => $accountId,
            'clientId' => $clientId,
        ];
    }
}
