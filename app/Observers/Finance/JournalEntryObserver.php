<?php

namespace App\Observers\Finance;

use App\Models\AuditLog;
use App\Models\Finance\JournalEntry;

class JournalEntryObserver
{
    /**
     * Handle the JournalEntry "created" event.
     */
    public function created(JournalEntry $journalEntry): void
    {
        AuditLog::log(
            JournalEntry::class,
            $journalEntry->id,
            'created',
            auth()->id(),
            null,
            $journalEntry->toArray(),
            "تم إنشاء قيد محاسبي: {$journalEntry->entry_number}"
        );
    }

    /**
     * Handle the JournalEntry "updated" event.
     */
    public function updated(JournalEntry $journalEntry): void
    {
        if (! $journalEntry->isDirty()) {
            return;
        }

        $changes = $journalEntry->getChanges();
        $original = $journalEntry->getOriginal();

        // Track specific important changes
        $importantFields = ['status', 'approved_by', 'posted_by', 'total_debit', 'total_credit'];
        $relevantChanges = array_intersect_key($changes, array_flip($importantFields));

        if (empty($relevantChanges)) {
            return;
        }

        $oldValues = array_intersect_key($original, array_flip(array_keys($relevantChanges)));
        $newValues = $relevantChanges;

        $description = $this->getChangeDescription($relevantChanges, $journalEntry);

        AuditLog::log(
            JournalEntry::class,
            $journalEntry->id,
            'updated',
            auth()->id(),
            $oldValues,
            $newValues,
            $description
        );
    }

    /**
     * Handle the JournalEntry "deleted" event.
     */
    public function deleted(JournalEntry $journalEntry): void
    {
        AuditLog::log(
            JournalEntry::class,
            $journalEntry->id,
            'deleted',
            auth()->id(),
            $journalEntry->toArray(),
            null,
            "تم حذف قيد محاسبي: {$journalEntry->entry_number}"
        );
    }

    /**
     * Get description for changes
     */
    protected function getChangeDescription(array $changes, JournalEntry $entry): string
    {
        $descriptions = [];

        if (isset($changes['status'])) {
            $descriptions[] = "تغيير الحالة من {$entry->getOriginal('status')} إلى {$changes['status']}";
        }

        if (isset($changes['approved_by'])) {
            $descriptions[] = 'تمت الموافقة على القيد';
        }

        if (isset($changes['posted_by'])) {
            $descriptions[] = 'تم ترحيل القيد';
        }

        if (isset($changes['total_debit']) || isset($changes['total_credit'])) {
            $descriptions[] = 'تغيير في المبالغ';
        }

        return implode(' - ', $descriptions) ?: "تعديل قيد محاسبي: {$entry->entry_number}";
    }
}
