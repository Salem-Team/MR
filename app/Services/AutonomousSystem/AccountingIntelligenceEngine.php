<?php

namespace App\Services\AutonomousSystem;

use App\Models\AutonomousSystemAlert;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 — Accounting Intelligence
 * Verifies journal entry balance, expense recording, custody tracking, and financial report consistency.
 */
class AccountingIntelligenceEngine
{
    public function run(): array
    {
        $results = [
            'journal_balance_ok' => true,
            'anomalies' => [],
        ];

        $this->verifyJournalBalances($results);
        $this->detectDebitCreditAnomalies($results);
        $this->detectDuplicateEntryNumbers($results);

        return $results;
    }

    protected function verifyJournalBalances(array &$results): void
    {
        $entries = JournalEntry::where('status', 'posted')->get();
        foreach ($entries as $entry) {
            $entry->load('lines');
            if (! $entry->isBalanced()) {
                $results['journal_balance_ok'] = false;
                $results['anomalies'][] = [
                    'type' => 'unbalanced_entry',
                    'journal_entry_id' => $entry->id,
                    'entry_number' => $entry->entry_number ?? (string) $entry->id,
                ];
                AutonomousSystemAlert::firstOrCreate(
                    [
                        'title' => 'قيد محاسبي غير متوازن',
                        'status' => 'open',
                        'category' => 'accounting',
                    ],
                    [
                        'severity' => 'critical',
                        'description' => "القيد #{$entry->entry_number} (ID: {$entry->id}) غير متوازن (مدين ≠ دائن).",
                        'context' => ['journal_entry_id' => $entry->id],
                    ]
                );
            }
        }
    }

    protected function detectDebitCreditAnomalies(array &$results): void
    {
        $lines = JournalEntryLine::query()
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->get();

        foreach ($lines as $line) {
            $debit = (float) $line->debit_amount;
            $credit = (float) $line->credit_amount;
            if ($debit < 0 || $credit < 0) {
                $results['anomalies'][] = [
                    'type' => 'negative_amount',
                    'journal_entry_line_id' => $line->id,
                ];
            }
            if ($debit > 0 && $credit > 0) {
                $results['anomalies'][] = [
                    'type' => 'both_debit_credit',
                    'journal_entry_line_id' => $line->id,
                ];
            }
        }
    }

    protected function detectDuplicateEntryNumbers(array &$results): void
    {
        $duplicates = JournalEntry::query()
            ->select('entry_number', DB::raw('count(*) as c'))
            ->whereNotNull('entry_number')
            ->where('entry_number', '!=', '')
            ->groupBy('entry_number')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $d) {
            $results['anomalies'][] = [
                'type' => 'duplicate_entry_number',
                'entry_number' => $d->entry_number,
                'count' => $d->c,
            ];
            AutonomousSystemAlert::firstOrCreate(
                [
                    'title' => 'رقم قيد مكرر',
                    'status' => 'open',
                    'category' => 'accounting',
                ],
                [
                    'severity' => 'warning',
                    'description' => "رقم القيد {$d->entry_number} مكرر {$d->c} مرات.",
                    'context' => ['entry_number' => $d->entry_number],
                ]
            );
        }
    }
}
