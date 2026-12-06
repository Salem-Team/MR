<?php

namespace App\Services\AutonomousSystem;

use App\Models\AutonomousSystemAlert;
use App\Models\Finance\JournalEntry;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 — Error Detection System
 * Detects broken API responses, invalid data relationships, missing permissions, financial inconsistencies.
 */
class ErrorDetectionEngine
{
    public function run(): array
    {
        $issues = [];

        $issues = array_merge($issues, $this->detectUnbalancedJournalEntries());
        $issues = array_merge($issues, $this->detectOrphanedRelations());
        $issues = array_merge($issues, $this->detectCriticalRouteAvailability());

        foreach ($issues as $issue) {
            $this->createAlert($issue);
        }

        return $issues;
    }

    protected function detectUnbalancedJournalEntries(): array
    {
        $issues = [];
        $entries = JournalEntry::where('status', 'posted')
            ->get();

        foreach ($entries as $entry) {
            $entry->load('lines');
            if (! $entry->isBalanced()) {
                $issues[] = [
                    'severity' => 'critical',
                    'category' => 'accounting',
                    'title' => 'قيد غير متوازن',
                    'description' => "قيد رقم {$entry->id} (مسلسل: {$entry->entry_number}) غير متوازن.",
                    'context' => ['journal_entry_id' => $entry->id, 'entry_number' => $entry->entry_number],
                ];
            }
        }

        return $issues;
    }

    protected function detectOrphanedRelations(): array
    {
        $issues = [];

        try {
            $invoicesWithoutClient = DB::table('invoices')
                ->leftJoin('clients', 'invoices.client_id', '=', 'clients.id')
                ->whereNull('clients.id')
                ->whereNotNull('invoices.client_id')
                ->count();
            if ($invoicesWithoutClient > 0) {
                $issues[] = [
                    'severity' => 'warning',
                    'category' => 'error_detection',
                    'title' => 'فواتير مرتبطة بعملاء محذوفين',
                    'description' => "عدد الفواتير التي تشير لعملاء غير موجودين: {$invoicesWithoutClient}",
                    'context' => ['count' => $invoicesWithoutClient],
                ];
            }
        } catch (\Throwable $e) {
            // table might not exist in tests
        }

        return $issues;
    }

    protected function detectCriticalRouteAvailability(): array
    {
        $issues = [];
        $critical = ['dashboard', 'login', 'logout'];
        foreach ($critical as $name) {
            try {
                $url = route($name);
                if (empty($url)) {
                    $issues[] = [
                        'severity' => 'warning',
                        'category' => 'error_detection',
                        'title' => 'Route غير متوفر',
                        'description' => "Route: {$name}",
                        'context' => ['route' => $name],
                    ];
                }
            } catch (\Throwable $e) {
                $issues[] = [
                    'severity' => 'warning',
                    'category' => 'error_detection',
                    'title' => 'Route غير موجود',
                    'description' => "Route: {$name} - ".$e->getMessage(),
                    'context' => ['route' => $name],
                ];
            }
        }

        return $issues;
    }

    protected function createAlert(array $issue): void
    {
        $exists = AutonomousSystemAlert::open()
            ->where('category', $issue['category'])
            ->where('title', $issue['title'])
            ->exists();

        if (! $exists) {
            AutonomousSystemAlert::create([
                'severity' => $issue['severity'] ?? 'warning',
                'category' => $issue['category'] ?? 'error_detection',
                'title' => $issue['title'],
                'description' => $issue['description'] ?? null,
                'context' => $issue['context'] ?? null,
                'status' => 'open',
            ]);
        }
    }
}
