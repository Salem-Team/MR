<?php

declare(strict_types=1);

namespace App\Services\Finance;

/**
 * يحدد ما إذا كان محتوى تقرير مالي «فارغاً» بحيث لا يُنصح بتصدير ملف.
 */
final class FinanceReportExportEmptyChecker
{
    public static function isEmpty(string $reportType, mixed $data): bool
    {
        if ($data === null) {
            return true;
        }

        if (! is_array($data)) {
            return true;
        }

        return match ($reportType) {
            'trial-balance' => self::trialBalanceEmpty($data),
            'general-ledger' => self::generalLedgerEmpty($data),
            'balance-sheet' => self::balanceSheetEmpty($data),
            'income-statement' => self::incomeStatementEmpty($data),
            'cash-flow' => self::cashFlowEmpty($data),
            'client-statement' => self::clientStatementEmpty($data),
            'expense-report' => self::expenseReportEmpty($data),
            'project-profitability' => self::projectProfitabilityEmpty($data),
            'accounts-receivable', 'accounts-payable' => self::arApEmpty($data),
            default => self::incomeStatementEmpty($data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function trialBalanceEmpty(array $data): bool
    {
        return empty($data['accounts']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function generalLedgerEmpty(array $data): bool
    {
        $entries = $data['entries'] ?? [];

        return $entries === []
            && abs((float) ($data['opening_balance'] ?? 0)) < 0.01
            && abs((float) ($data['closing_balance'] ?? 0)) < 0.01;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function balanceSheetEmpty(array $data): bool
    {
        $a = abs((float) ($data['assets']['total'] ?? 0));
        $l = abs((float) ($data['liabilities']['total'] ?? 0));
        $e = abs((float) ($data['equity']['total'] ?? 0));

        return $a < 0.01 && $l < 0.01 && $e < 0.01;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function incomeStatementEmpty(array $data): bool
    {
        $rev = $data['revenue']['items'] ?? [];
        $exp = $data['expenses']['items'] ?? [];

        return $rev === [] && $exp === [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function cashFlowEmpty(array $data): bool
    {
        return abs((float) ($data['net_change'] ?? 0)) < 0.01
            && abs((float) ($data['opening_balance'] ?? 0)) < 0.01
            && abs((float) ($data['closing_balance'] ?? 0)) < 0.01
            && abs((float) ($data['operating_activities']['net'] ?? 0)) < 0.01
            && abs((float) ($data['investing_activities']['net'] ?? 0)) < 0.01
            && abs((float) ($data['financing_activities']['net'] ?? 0)) < 0.01;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function clientStatementEmpty(array $data): bool
    {
        $tx = $data['transactions'] ?? [];

        return $tx === []
            && abs((float) ($data['total_debit'] ?? 0)) < 0.01
            && abs((float) ($data['total_credit'] ?? 0)) < 0.01
            && abs((float) ($data['opening_balance'] ?? 0)) < 0.01;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function expenseReportEmpty(array $data): bool
    {
        return ((int) ($data['total_count'] ?? 0)) === 0
            && abs((float) ($data['total_expenses'] ?? 0)) < 0.01;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function projectProfitabilityEmpty(array $data): bool
    {
        $projects = $data['projects'] ?? [];
        if ($projects === []) {
            return true;
        }
        foreach ($projects as $p) {
            if (! is_array($p)) {
                continue;
            }
            if (abs((float) ($p['client_total'] ?? $p['revenue'] ?? 0)) > 0.01
                || abs((float) ($p['expenses'] ?? $p['costs'] ?? 0)) > 0.01
                || abs((float) ($p['profit'] ?? 0)) > 0.01) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function arApEmpty(array $data): bool
    {
        $inv = $data['invoices'] ?? [];

        return $inv === [] && abs((float) ($data['grand_total'] ?? 0)) < 0.01;
    }
}
