<?php

namespace App\Services\AiErpBrain;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Custody;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3 — Automated Module Auditing.
 * Verifies features, data flows, DB relations, and critical paths.
 */
class ModuleAuditService
{
    protected array $issues = [];

    public function run(): array
    {
        $this->issues = [];
        $this->checkClientsModule();
        $this->checkFinanceModule();
        $this->checkCustodyModule();
        $this->checkAuditLogsModule();
        $this->checkUsersAndRoles();

        return [
            'ok' => empty($this->issues),
            'issues' => $this->issues,
        ];
    }

    protected function checkClientsModule(): void
    {
        try {
            Client::query()->limit(1)->exists();
        } catch (\Throwable $e) {
            $this->issues[] = ['module' => 'clients', 'message' => $e->getMessage()];
        }
    }

    protected function checkFinanceModule(): void
    {
        try {
            $openPeriod = FiscalPeriod::getCurrentPeriod();
            if ($openPeriod) {
                $draftCount = JournalEntry::where('status', 'draft')->where('fiscal_period_id', $openPeriod->id)->count();
                $postedCount = JournalEntry::where('status', 'posted')->where('fiscal_period_id', $openPeriod->id)->count();
                if ($postedCount > 0) {
                    $unbalancedExists = JournalEntry::where('status', 'posted')
                        ->where('fiscal_period_id', $openPeriod->id)
                        ->whereRaw('ABS(CAST(total_debit AS DECIMAL(20,4)) - CAST(total_credit AS DECIMAL(20,4))) >= 0.01')
                        ->exists();
                    if ($unbalancedExists) {
                        $this->issues[] = ['module' => 'finance', 'message' => 'Some posted journal entries are not balanced (debit != credit)'];
                    }
                }
            }
            Invoice::query()->limit(1)->exists();
        } catch (\Throwable $e) {
            $this->issues[] = ['module' => 'finance', 'message' => $e->getMessage()];
        }
    }

    protected function checkCustodyModule(): void
    {
        try {
            if (class_exists(Custody::class)) {
                Custody::query()->limit(1)->exists();
            }
        } catch (\Throwable $e) {
            $this->issues[] = ['module' => 'custodies', 'message' => $e->getMessage()];
        }
    }

    protected function checkAuditLogsModule(): void
    {
        try {
            AuditLog::query()->orderByDesc('id')->limit(1)->first();
        } catch (\Throwable $e) {
            $this->issues[] = ['module' => 'audit_logs', 'message' => $e->getMessage()];
        }
    }

    protected function checkUsersAndRoles(): void
    {
        try {
            $userWithRole = User::whereHas('roles')->count();
            $totalUsers = User::count();
            if ($totalUsers > 0 && $userWithRole === 0) {
                $this->issues[] = ['module' => 'users', 'message' => 'No users have roles assigned (role_permission may not work)'];
            }
        } catch (\Throwable $e) {
            $this->issues[] = ['module' => 'users', 'message' => $e->getMessage()];
        }
    }
}
