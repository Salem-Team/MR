<?php

namespace App\Observers;

use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Services\Dashboard\DashboardDailyMetricsService;
use App\Services\Dashboard\DashboardSummaryCacheService;

/**
 * Incremental updates to dashboard_daily_metrics (does not touch tenant_work_counters).
 */
class DashboardDailyMetricsFinanceObserver
{
    public function __construct(
        private readonly DashboardDailyMetricsService $metrics,
        private readonly DashboardSummaryCacheService $summaryCache,
    ) {}

    public function created($model): void
    {
        if ($model instanceof Invoice) {
            $this->metrics->recordInvoiceChange(null, $model);
            $this->flushFinanceSummaryCache($model);
        } elseif ($model instanceof Payment) {
            $this->metrics->recordPaymentChange(null, $model);
            $this->flushFinanceSummaryCache($model);
        }
    }

    public function updated($model): void
    {
        if ($model instanceof Invoice) {
            if ($model->wasChanged('deleted_at')) {
                return;
            }
            $before = new Invoice;
            $before->forceFill(array_merge($model->getRawOriginal(), ['id' => $model->id]));
            $this->metrics->recordInvoiceChange($before, $model);
            $this->flushFinanceSummaryCache($model);
        } elseif ($model instanceof Payment) {
            if ($model->wasChanged('deleted_at')) {
                return;
            }
            $before = new Payment;
            $before->forceFill(array_merge($model->getRawOriginal(), ['id' => $model->id]));
            $this->metrics->recordPaymentChange($before, $model);
            $this->flushFinanceSummaryCache($model);
        }
    }

    public function deleting($model): void
    {
        if ($model instanceof Invoice) {
            $after = $model->replicate();
            $after->deleted_at = $after->deleted_at ?? now();
            $this->metrics->recordInvoiceChange($model, $after);
            $this->flushFinanceSummaryCache($model);
        } elseif ($model instanceof Payment) {
            $after = $model->replicate();
            $after->deleted_at = $after->deleted_at ?? now();
            $this->metrics->recordPaymentChange($model, $after);
            $this->flushFinanceSummaryCache($model);
        }
    }

    public function restored($model): void
    {
        if ($model instanceof Invoice) {
            $before = $model->replicate();
            $before->deleted_at = now();
            $this->metrics->recordInvoiceChange($before, $model);
            $this->flushFinanceSummaryCache($model);
        } elseif ($model instanceof Payment) {
            $before = $model->replicate();
            $before->deleted_at = now();
            $this->metrics->recordPaymentChange($before, $model);
            $this->flushFinanceSummaryCache($model);
        }
    }

    private function flushFinanceSummaryCache(Invoice|Payment $model): void
    {
        $tid = (int) ($model->tenant_id ?? 0);
        if ($tid > 0) {
            $this->summaryCache->flushTenant($tid);
        }
    }
}
