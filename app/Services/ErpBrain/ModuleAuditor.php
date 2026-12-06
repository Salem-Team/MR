<?php

namespace App\Services\ErpBrain;

use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3 — Automated Module Auditing.
 * Verifies features, data flows, DB relations, and API behavior (via existence of data).
 */
class ModuleAuditor
{
    public function __construct(
        private SmartAlertService $alerts
    ) {}

    public function run(): array
    {
        $results = [
            'clients' => $this->auditClients(),
            'finance' => $this->auditFinance(),
            'users_roles' => $this->auditUsersRoles(),
            'database_relations' => $this->auditDatabaseRelations(),
        ];
        $passed = 0;
        $failed = 0;
        foreach ($results as $r) {
            if (is_array($r) && isset($r['ok'])) {
                $r['ok'] ? $passed++ : $failed++;
            }
        }
        if ($failed > 0) {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_WARNING,
                SmartAlertService::CATEGORY_MODULE,
                'فشل في تدقيق الوحدات',
                'فشل '.$failed.' فحص من فحوصات الوحدات.',
                'ModuleAuditor',
                $results,
                url('/ai-erp-brain')
            );
        }

        return ['results' => $results, 'passed' => $passed, 'failed' => $failed];
    }

    protected function auditClients(): array
    {
        try {
            $total = Client::count();
            $withEmail = Client::whereNotNull('email')->where('email', '!=', '')->count();

            return ['ok' => true, 'total' => $total, 'with_email' => $withEmail];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function auditFinance(): array
    {
        try {
            $posted = JournalEntry::where('status', 'posted')->count();
            $drafts = JournalEntry::where('status', 'draft')->count();
            $invoices = Invoice::count();
            $unbalanced = 0;
            foreach (JournalEntry::where('status', 'posted')->get() as $entry) {
                if (abs((float) $entry->total_debit - (float) $entry->total_credit) >= 0.01) {
                    $unbalanced++;
                }
            }
            $ok = $unbalanced === 0;
            if (! $ok) {
                $this->alerts->raise(
                    SmartAlertService::SEVERITY_ERROR,
                    SmartAlertService::CATEGORY_FINANCIAL,
                    'قيود يومية غير متوازنة',
                    "عدد القيود المرحلة غير المتوازنة: {$unbalanced}.",
                    'ModuleAuditor',
                    ['unbalanced_count' => $unbalanced],
                    route('finance.journal_entries.index')
                );
            }

            return [
                'ok' => $ok,
                'posted_entries' => $posted,
                'draft_entries' => $drafts,
                'invoices_count' => $invoices,
                'unbalanced_posted' => $unbalanced,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function auditUsersRoles(): array
    {
        try {
            $usersWithoutRole = User::whereDoesntHave('roles')->count();
            $activeUsers = User::whereNull('deleted_at')->where('status', 'active')->count();

            return [
                'ok' => true,
                'users_without_role' => $usersWithoutRole,
                'active_users' => $activeUsers,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function auditDatabaseRelations(): array
    {
        $issues = [];
        try {
            // Invoices should have valid client_id
            $orphanInvoices = Invoice::whereDoesntHave('client')->count();
            if ($orphanInvoices > 0) {
                $issues[] = "invoices_with_invalid_client: {$orphanInvoices}";
            }

            return ['ok' => count($issues) === 0, 'issues' => $issues];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'issues' => $issues];
        }
    }
}
