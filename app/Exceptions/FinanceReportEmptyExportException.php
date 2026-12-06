<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * لا توجد بيانات كافية لتوليد ملف التصدير (PDF/XLSX).
 */
final class FinanceReportEmptyExportException extends \RuntimeException
{
    public static function make(): self
    {
        return new self(__('exports.finance_no_data'));
    }
}
