<?php

namespace App\Observers\Finance;

use App\Models\AuditLog;
use App\Models\Finance\FiscalPeriod;

class FiscalPeriodObserver
{
    /**
     * Handle the FiscalPeriod "created" event.
     */
    public function created(FiscalPeriod $fiscalPeriod): void
    {
        FiscalPeriod::clearPeriodsListCache($fiscalPeriod->tenant_id);
        AuditLog::log(
            FiscalPeriod::class,
            $fiscalPeriod->id,
            'created',
            auth()->id(),
            null,
            $fiscalPeriod->toArray(),
            "تم إنشاء فترة محاسبية: {$fiscalPeriod->period_name}"
        );
    }

    /**
     * Handle the FiscalPeriod "updated" event.
     */
    public function updated(FiscalPeriod $fiscalPeriod): void
    {
        if (! $fiscalPeriod->isDirty()) {
            return;
        }

        $changes = $fiscalPeriod->getChanges();
        $original = $fiscalPeriod->getOriginal();

        // Track important changes
        $importantFields = ['status', 'closed_by', 'closed_at'];
        $relevantChanges = array_intersect_key($changes, array_flip($importantFields));
        FiscalPeriod::clearPeriodsListCache($fiscalPeriod->tenant_id);
        if ($fiscalPeriod->wasChanged('tenant_id')) {
            $orig = $fiscalPeriod->getOriginal('tenant_id');
            if ($orig !== null && $orig !== $fiscalPeriod->tenant_id) {
                FiscalPeriod::clearPeriodsListCache((int) $orig);
            }
        }

        if (empty($relevantChanges)) {
            return;
        }

        $oldValues = array_intersect_key($original, array_flip(array_keys($relevantChanges)));
        $newValues = $relevantChanges;

        $description = $this->getChangeDescription($relevantChanges, $fiscalPeriod);

        AuditLog::log(
            FiscalPeriod::class,
            $fiscalPeriod->id,
            'updated',
            auth()->id(),
            $oldValues,
            $newValues,
            $description
        );
    }

    /**
     * Handle the FiscalPeriod "deleted" event.
     */
    public function deleted(FiscalPeriod $fiscalPeriod): void
    {
        FiscalPeriod::clearPeriodsListCache($fiscalPeriod->tenant_id);
        AuditLog::log(
            FiscalPeriod::class,
            $fiscalPeriod->id,
            'deleted',
            auth()->id(),
            $fiscalPeriod->toArray(),
            null,
            "تم حذف فترة محاسبية: {$fiscalPeriod->period_name}"
        );
    }

    /**
     * Get description for changes
     */
    protected function getChangeDescription(array $changes, FiscalPeriod $period): string
    {
        if (isset($changes['status']) && $changes['status'] === 'Closed') {
            return "تم إغلاق الفترة المحاسبية: {$period->period_name}";
        }

        if (isset($changes['status']) && $changes['status'] === 'Open') {
            return "تم إعادة فتح الفترة المحاسبية: {$period->period_name}";
        }

        return "تعديل فترة محاسبية: {$period->period_name}";
    }
}
